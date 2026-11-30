<?php

namespace App\Http\Controllers;

use App\Console\Attributes\AdminCommand;
use App\Enums\CommandGroup;
use App\Enums\CommandRun;
use Illuminate\Console\Command;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use ReflectionClass;
use Symfony\Component\Console\Output\BufferedOutput;

class CommandController extends Controller {
    public function index() {
        $schedules = $this->schedules();
        return collect($this->customCommands())
            ->map(function (Command $command, string $name) use ($schedules) {
                $meta = $this->meta($command);
                return [
                    'name'        => $name,
                    'description' => $command->getDescription(),
                    'group'       => $meta->group,
                    'run'         => $meta->run,
                    'schedules'   => $schedules[$name] ?? [],
                ];
            })
            ->values();
    }
    public function execute() {
        $name    = $this->getBody()->command ?? null;
        $command = $this->customCommands()[$name] ?? null;
        if (! $command || $this->meta($command)->run === CommandRun::Never) {
            return response()->json(['error' => 'Command not allowed'], 403);
        }

        Log::info('Command executed from admin UI', ['command' => $name, 'user' => Auth::id()]);
        try {
            $output   = new BufferedOutput;
            $exitCode = Artisan::call($name, [], $output);
            return response()->json([
                'success'     => $exitCode === Command::SUCCESS,
                'exit_code'   => $exitCode,
                'output'      => $output->fetch(),
                'command'     => $name,
                'executed_at' => now(),
                'executed_by' => Auth::user()->name ?? 'Unknown',
            ]);
        } catch (\Exception $e) {
            return response()->json(['success' => false, 'error' => $e->getMessage(), 'command' => $name], 500);
        }
    }

    /** @return array<string, Command> */
    private function customCommands(): array {
        return array_filter(Artisan::all(), fn ($command) => str_starts_with($command::class, 'App\\Console\\Commands\\'));
    }

    private function meta(Command $command): AdminCommand {
        $attribute = (new ReflectionClass($command))->getAttributes(AdminCommand::class)[0] ?? null;
        return $attribute?->newInstance() ?? new AdminCommand(CommandGroup::Maintenance);
    }

    /** @return array<string, list<array{cron: string, args: string}>> */
    private function schedules(): array {
        if (! app()->runningInConsole()) {
            require_once base_path('routes/console.php');
        }
        $map = [];
        foreach (app(Schedule::class)->events() as $event) {
            if (preg_match('/artisan["\']?\s+["\']?([^\s"\'{]+)["\']?\s*(.*)$/', $event->command ?? '', $matches)) {
                $map[$matches[1]][] = ['cron' => $event->expression, 'args' => trim(str_replace(['"', "'"], '', $matches[2]))];
            }
        }
        return $map;
    }
}
