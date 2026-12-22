<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    private const TOPICS = [
        'requirements'   => ['Anforderungen & Umfang', '#135BCD', 'description'],
        'planning'       => ['Schätzung & Zeitplan', '#FFA200', 'event'],
        'communication'  => ['Kommunikation & Abstimmung', '#0A8BC9', 'forum'],
        'input'          => ['Zuarbeit', '#05AAB8', 'inventory_2'],
        'testing'        => ['Testing, Feedback & Abnahme', '#7B0DCF', 'fact_check'],
        'quality'        => ['Qualität', '#F9001D', 'bug_report'],
        'codebase'       => ['Codebasis & Bestand', '#391AD2', 'code'],
        'infrastructure' => ['Infrastruktur & Drittanbieter', '#888888', 'cloud'],
        'tooling'        => ['Werkzeuge & Doku', '#00C9A7', 'construction'],
        'team'           => ['Team & Know-how', '#30E800', 'groups'],
        'collaboration'  => ['Zusammenarbeit & Zufriedenheit', '#DC0094', 'handshake'],
    ];
    private const KEYWORDS = [
        'collaboration'  => '/happy|zufrieden|zusammenarbeit|beziehung/i',
        'communication'  => '/kommun|antwort|abstimm|meeting|absprache|vorbei geredet/i',
        'testing'        => '/test|feedback|abnahme|issue/i',
        'planning'       => '/schätz|deadline|termin|zeitplan|zeitbudget|puffer|zeitlich/i',
        'requirements'   => '/anforder|verständnis|umfang|scope|umfassend|komplexität/i',
        'input'          => '/daten|inhalt|zugang|zuarbeit|anlieferung/i',
        'quality'        => '/bug|fehler|qualit|versuch/i',
        'codebase'       => '/code|struktur|altsystem|legacy|framework|refactor/i',
        'infrastructure' => '/store|cloudflare|cors|cach|hoster|server|drittanbieter|api/i',
        'tooling'        => '/mantis|doku|tool|ki-|gitlab|jira/i',
        'team'           => '/know|routine|einarbeit|quereinstieg|team|urlaub|krank/i',
    ];
    private const LEGACY_FALLBACK = [
        'Customer'  => ['communication', 'customer'],
        'Process'   => ['communication', 'internal'],
        'Technical' => ['codebase', 'internal'],
        'Planning'  => ['planning', 'internal'],
    ];
    private const LEGACY_CATEGORIES = [
        'Customer'  => ['#0A8BC9', 'person'],
        'Process'   => ['#30E800', 'sync'],
        'Technical' => ['#F9001D', 'code'],
        'Planning'  => ['#FFA200', 'event'],
    ];

    public function up(): void {
        Schema::table('debrief_project_debriefs', function (Blueprint $table) {
            $table->json('facts')->nullable()->after('status');
        });
        Schema::table('debrief_problem_project_debrief', function (Blueprint $table) {
            $table->decimal('impact_hours', 8, 2)->nullable()->after('severity');
        });
        foreach (['debrief_problems', 'debrief_positives'] as $table) {
            Schema::table($table, function (Blueprint $table) {
                $table->enum('side', ['customer', 'internal', 'third_party'])->nullable()->after('debrief_problem_category_id');
            });
        }
        Schema::create('debrief_actions', function (Blueprint $table) {
            $table->increments('id');
            $table->timestamps();
            $table->softDeletes();
            $table->unsignedInteger('debrief_project_debrief_id');
            $table->unsignedInteger('debrief_problem_id')->nullable();
            $table->string('title');
            $table->unsignedInteger('assigned_user_id')->nullable();
            $table->date('due_at')->nullable();
            $table->dateTime('done_at')->nullable();
            $table->enum('effect', ['helped', 'no_effect'])->nullable();

            $table->foreign('debrief_project_debrief_id')->references('id')->on('debrief_project_debriefs')->onDelete('cascade');
            $table->foreign('debrief_problem_id')->references('id')->on('debrief_problems')->onDelete('set null');
            $table->foreign('assigned_user_id')->references('id')->on('users')->onDelete('set null');
        });

        $this->replaceCategoriesWithTopics();
    }
    public function down(): void {
        $this->restoreLegacyCategories();
        Schema::dropIfExists('debrief_actions');
        foreach (['debrief_problems', 'debrief_positives'] as $table) {
            Schema::table($table, function (Blueprint $table) {
                $table->dropColumn('side');
            });
        }
        Schema::table('debrief_problem_project_debrief', function (Blueprint $table) {
            $table->dropColumn('impact_hours');
        });
        Schema::table('debrief_project_debriefs', function (Blueprint $table) {
            $table->dropColumn('facts');
        });
    }
    private function replaceCategoriesWithTopics(): void {
        $legacy = DB::table('debrief_problem_categories')->pluck('name', 'id');

        $topicIds = [];
        $position = 100;
        foreach (self::TOPICS as $key => [$name, $color, $icon]) {
            $topicIds[$key] = DB::table('debrief_problem_categories')->insertGetId([
                'name'       => $name,
                'color'      => $color,
                'icon'       => $icon,
                'position'   => $position++,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        foreach (['debrief_problems', 'debrief_positives'] as $table) {
            foreach (DB::table($table)->get(['id', 'title', 'debrief_problem_category_id']) as $row) {
                [$topic, $side] = $this->classify($row->title, $legacy[$row->debrief_problem_category_id] ?? null);
                DB::table($table)->where('id', $row->id)->update([
                    'debrief_problem_category_id' => $topicIds[$topic],
                    'side'                        => $side,
                ]);
            }
        }

        DB::table('debrief_problem_categories')->whereIn('id', $legacy->keys())->delete();
        DB::table('debrief_problem_categories')->update(['position' => DB::raw('position - 99')]);
    }
    private function restoreLegacyCategories(): void {
        $legacyIds = [];
        $position  = 1;
        foreach (self::LEGACY_CATEGORIES as $name => [$color, $icon]) {
            $legacyIds[$name] = DB::table('debrief_problem_categories')->insertGetId([
                'name'       => $name,
                'color'      => $color,
                'icon'       => $icon,
                'position'   => $position++,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $topics = DB::table('debrief_problem_categories')->whereIn('name', array_column(self::TOPICS, 0))->pluck('name', 'id');
        $keys   = array_combine(array_column(self::TOPICS, 0), array_keys(self::TOPICS));

        foreach (['debrief_problems', 'debrief_positives'] as $table) {
            foreach (DB::table($table)->get(['id', 'debrief_problem_category_id', 'side']) as $row) {
                $topic  = $keys[$topics[$row->debrief_problem_category_id] ?? ''] ?? null;
                $legacy = match (true) {
                    $row->side === 'customer'                                                    => 'Customer',
                    in_array($topic, ['codebase', 'quality', 'infrastructure', 'tooling'], true) => 'Technical',
                    in_array($topic, ['planning', 'requirements'], true)                         => 'Planning',
                    default                                                                      => 'Process',
                };
                DB::table($table)->where('id', $row->id)->update(['debrief_problem_category_id' => $legacyIds[$legacy]]);
            }
        }

        DB::table('debrief_problem_categories')->whereIn('id', $topics->keys())->delete();
    }
    private function classify(string $title, ?string $legacyCategory): array {
        $fallback = self::LEGACY_FALLBACK[$legacyCategory] ?? ['communication', null];
        foreach (self::KEYWORDS as $topic => $pattern) {
            if (preg_match($pattern, $title)) {
                return [$topic, $topic === 'infrastructure' ? 'third_party' : $fallback[1]];
            }
        }
        return $fallback;
    }
};
