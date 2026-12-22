<?php

namespace App\Models;

use App\Actions\User\CalculateUserWorkloadStats;
use App\Actions\User\GetFocusAccuracyData;
use App\Actions\User\GetPredictionAccuracyData;
use App\Actions\User\GetUserAddressBook;
use App\Builders\UserBuilder;
use App\Casts\Permission;
use App\Enums\VacationState;
use App\Http\Controllers\VacationController;
use App\Queries\TimeBasedEmploymentQuery;
use App\Traits\CustomModelTrait;
use App\Traits\HasFocusDisplay;
use App\Traits\HasI18nTrait;
use App\Traits\HasParams;
use App\Traits\HasTasksTrait;
use App\Traits\VcardGenderTrait;
use App\Traits\VcardTrait;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Carbon\CarbonPeriod;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Laravel\Sanctum\HasApiTokens;
use Laravel\Sanctum\PersonalAccessToken;
use Spatie\Permission\Traits\HasRoles;

class User extends BaseAuthenticatable {
    use CustomModelTrait;
    use HasApiTokens;
    use HasFactory;
    use HasFocusDisplay;
    use HasI18nTrait;
    use HasParams;
    use HasRoles {
        assignRole as private spatieAssignRole;
        removeRole as private spatieRemoveRole;
        syncRoles as private spatieSyncRoles;
    }
    use HasTasksTrait;
    use Notifiable;
    use VcardGenderTrait;
    use VcardTrait;

    protected $guard_name = 'api';
    protected $hidden     = ['password', 'remember_token', 'created_at', 'updated_at', 'deleted_at'];
    protected $with       = ['activeEmployment'];
    protected $appends    = ['icon', 'class', 'is_retired', 'name', 'path', 'gender'];
    protected $fillable   = ['color', 'current_focus_id', 'current_focus_type', 'name', 'email', 'password', 'vcard', 'work_zip'];

    public const API_TOKEN_NAME             = 'api';
    public const SESSION_TOKEN_DAYS         = 7;
    private const DEFAULT_DASHBOARD_WIDGETS = [
        ['widget-my-working-time' => null, 'widget-project-running' => 'project_manager'],
        ['widget-prepared-invoices' => 'financial', 'widget-unpaid-invoices' => 'financial'],
        ['widget-revenue-current-year' => 'financial', 'widget-revenue-monthly' => 'financial'],
        ['widget-hr-team' => null, 'widget-project-acquisitions' => 'project_manager'],
    ];

    /** @var array<int|string, string[]> */
    private static array $roleNames = [];

    protected function casts(): array {
        return [
            'revenue' => Permission::class.':financial',
        ];
    }
    public function getPredictionAccuracyData($startDate): array {
        return app(GetPredictionAccuracyData::class)->execute($this, $startDate);
    }
    public function getFocusAccuracyData($startDate): array {
        return app(GetFocusAccuracyData::class)->execute($this, $startDate);
    }
    public function getIconAttribute(): string {
        return 'users/'.$this->id.'/icon?'.($this->updated_at ? $this->updated_at->timestamp : '');
    }
    public function getIsRetiredAttribute(): bool {
        if ($this->relationLoaded('activeEmployment')) {
            return is_null($this->activeEmployment);
        }
        return ! $this->activeEmployments()->exists();
    }
    public function activeEmployment() {
        return $this->hasOne(UserEmployment::class)->where('is_active', true)->latest();
    }
    public function getIsSickAttribute(): ?Carbon {
        if ($this->relationLoaded('active_sick_notes')) {
            return $this->active_sick_notes->sortByDesc('id')->first()?->ended_at;
        }
        return $this->active_sick_notes()->latest()->first()?->ended_at;
    }
    public function getIsOnVacationAttribute(): ?Carbon {
        if ($this->relationLoaded('activeVacations')) {
            return $this->activeVacations->sortByDesc('id')->first()?->ended_at;
        }
        return $this->activeVacations()->latest()->first()?->ended_at;
    }
    public function getAvailabilityStatusAttribute(): int {
        if ($this->current_focus) {
            return 1;
        }
        if ($this->relationLoaded('activeVacations') ? $this->activeVacations->isNotEmpty() : $this->activeVacations()->count()) {
            return -1;
        }
        if ($this->relationLoaded('active_sick_notes') ? $this->active_sick_notes->isNotEmpty() : $this->active_sick_notes()->count()) {
            return -2;
        }
        return 0;
    }
    public function getHpdAttribute(): float {
        if (count($this->activeEmployments)) {
            $ae = $this->activeEmployments[0];
            return ($ae->mo + $ae->tu + $ae->we + $ae->th + $ae->fr) / 5;
        }
        return 8;
    }
    public function getHpw(): float {
        if (count($this->activeEmployments)) {
            $ae = $this->activeEmployments[0];
            return $ae->mo + $ae->tu + $ae->we + $ae->th + $ae->fr;
        }
        return 40;
    }
    public function getHpwArray(): array {
        if (count($this->activeEmployments)) {
            $ae = $this->activeEmployments[0];
            return [$ae->mo, $ae->tu, $ae->we, $ae->th, $ae->fr, 0, 0];
        }
        return [8, 8, 8, 8, 8, 0, 0];
    }
    public function getLatestFociAttribute() {
        if ($this->relationLoaded('foci')) {
            return $this->foci
                ->filter(fn ($focus) => $focus->parent_id && $focus->parent_type)
                ->unique(fn ($item) => $item->parent_type.':'.$item->parent_id)
                ->map(fn ($_) => $_->only(['id', 'parent_name', 'parent_path']))
                ->take(10)
                ->values();
        }
        return Focus::query()
            ->where('user_id', $this->id)
            ->whereNotNull('parent_id')
            ->whereNotNull('parent_type')
            ->latest()
            ->limit(100)
            ->with('parent')
            ->get()
            ->unique(fn ($item) => $item->parent_type.':'.$item->parent_id)
            ->map(fn ($_) => $_->only(['id', 'parent_name', 'parent_path']))
            ->take(10)
            ->values();
    }
    public function getRoleNamesAttribute() {
        return $this->getRoleNames();
    }
    public function hasRole($roles, ?string $guard = null): bool {
        return $this->hasAnyRole($roles, $guard);
    }
    public function hasAnyRole($roles, ?string $guard = null): bool {
        if (is_string($roles)) {
            $roles = explode('|', $roles);
        }

        $own = $this->roleNames();

        return in_array('admin', $own, true) || (bool)array_intersect($own, (array)$roles);
    }
    public function assignRole(...$roles) {
        return tap($this->spatieAssignRole(...$roles), fn () => $this->forgetRoleNames());
    }
    public function removeRole($role) {
        return tap($this->spatieRemoveRole($role), fn () => $this->forgetRoleNames());
    }
    public function syncRoles(...$roles) {
        return tap($this->spatieSyncRoles(...$roles), fn () => $this->forgetRoleNames());
    }
    private function forgetRoleNames(): void {
        unset(self::$roleNames[$this->getKey()]);
    }
    private function roleNames(): array {
        if ($this->relationLoaded('roles')) {
            return $this->roles->pluck('name')->all();
        }
        if (! $key = $this->getKey()) {
            return [];
        }
        return self::$roleNames[$key] ??= $this->roles()->pluck('name')->all();
    }
    public function comments() {
        return $this->hasMany(Comment::class);
    }
    public function foci() {
        return $this->hasMany(Focus::class);
    }
    public function current_focus() {
        return $this->morphTo();
    }
    public function assignments() {
        return $this->hasManyMorph(Assignment::class);
    }
    public function projects() {
        return $this->morphedByMany(Project::class, 'parent', 'assignments', 'assignee_id');
    }
    public function activeProjects() {
        return $this->projects()->whereProgress(ProjectState::Running)->withPivot('hours_planned', 'hours_weekly', 'id');
    }
    public function marketingInitiatives() {
        return $this->belongsToMany(MarketingInitiative::class, 'marketing_initiative_user')
            ->withPivot(['role', 'receives_notifications'])
            ->withTimestamps();
    }
    public function marketingProspects() {
        return $this->hasMany(MarketingProspect::class);
    }
    public function activeVacations() {
        return $this->approvedVacations()
            ->where('started_at', '<', now())
            ->where('ended_at', '>=', now()->startOfDay());
    }
    public function active_sick_notes() {
        return $this->vacations()
            ->whereState(VacationState::Sick)
            ->where('started_at', '<', now())
            ->where('ended_at', '>=', now()->startOfDay());
    }
    public function assigned_projects($state = [ProjectState::Running]) {
        return $this->projects()->withPivot('hours_planned', 'hours_weekly', 'id')->whereProgress(ProjectState::Running);
    }
    public function assigned_companies() {
        return $this->morphedByMany(Company::class, 'parent', 'assignments', 'assignee_id')->withPivot('hours_planned', 'hours_weekly', 'id');
    }
    public function group() {
        return $this->belongsTo(UserGroup::class);
    }
    public function sentinels() {
        return $this->hasMany(Sentinel::class);
    }
    public function subscribedSentinels() {
        return $this->belongsToMany(Sentinel::class, 'sentinel_users');
    }
    public function predictions() {
        return $this->hasMany(InvoiceItemPrediction::class);
    }
    public function encryptions() {
        return $this->hasMany(Encryption::class);
    }
    public function vacation_grants() {
        return $this->hasMany(VacationGrant::class);
    }
    public function vacations() {
        return $this->hasManyThrough(Vacation::class, VacationGrant::class);
    }
    public function microsoft365Mailbox(): ?string {
        return $this->m365_object_id;
    }
    public function usesMicrosoft365(string $toggle): bool {
        return $this->m365_object_id && $this->param($toggle)->value === '1';
    }
    public function upcomingVacation(int $withinDays): ?Vacation {
        return $this->vacations()
            ->where('vacations.state', VacationState::Approved)
            ->where('vacations.started_at', '<=', today()->addDays($withinDays))
            ->where('vacations.ended_at', '>=', today())
            ->orderBy('vacations.started_at')
            ->first();
    }
    public function approvedVacations(?Carbon $after = null, ?Carbon $before = null) {
        $query = $this->vacations()->where('state', VacationState::Approved)->where('vacations.amount', '<', '0');
        if ($after) {
            $query->where('ended_at', '>', $after);
        }
        if ($before) {
            $query->where('started_at', '<', $before);
        }
        return $query;
    }
    public function currentSickNotes(?Carbon $after = null, ?Carbon $before = null) {
        $query = $this->vacations()->where('state', VacationState::Sick);
        if ($after) {
            $query->where('ended_at', '>', $after);
        }
        if ($before) {
            $query->where('started_at', '<', $before);
        }
        return $query;
    }
    public function employments() {
        return $this->hasMany(UserEmployment::class);
    }
    public function activeEmployments() {
        return $this->employments()->where('is_active', true);
    }
    public function timePayments() {
        return $this->hasMany(UserPaidTime::class);
    }
    public function milestones() {
        return $this->hasMany(Milestone::class);
    }
    public function getBreakDays(Carbon $startDate, Carbon $endDate): array {
        $breakMap = [];

        $approvedVacations = $this->approvedVacations($startDate->copy()->subDay(), $endDate->copy()->addDay())->get();
        foreach ($approvedVacations as $vac) {
            foreach (CarbonPeriod::create($vac->started_at, $vac->ended_at) as $date) {
                $breakMap[$date->format('Y-m-d')] = ['type' => 'vacation', 'name' => $vac->comment ?: 'Vacation'];
            }
        }

        $sickNotes = $this->currentSickNotes($startDate->copy()->subDay(), $endDate->copy()->addDay())->get();
        foreach ($sickNotes as $sick) {
            foreach (CarbonPeriod::create($sick->started_at, $sick->ended_at) as $date) {
                $breakMap[$date->format('Y-m-d')] = ['type' => 'sick', 'name' => 'Sick leave'];
            }
        }

        $holidays = app(VacationController::class)->indexHolidays($this->work_zip ?? '87435');
        foreach ($holidays as $holiday) {
            $holidayDate = Carbon::parse($holiday->datum);
            if ($holidayDate->between($startDate, $endDate)) {
                $breakMap[$holidayDate->format('Y-m-d')] = ['type' => 'holiday', 'name' => $holiday->name];
            }
        }
        return $breakMap;
    }
    public function getWeeklyAssignments(): array {
        $assignments = [];
        $meId        = (int)Param::get('ME_ID')->value;

        $allAssignments = Assignment::where('assignee_id', $this->id)
            ->where('assignee_type', self::class)
            ->where('hours_weekly', '>', 0)
            ->with('parent')
            ->get();

        foreach ($allAssignments as $assignment) {
            $parent    = $assignment->parent;
            $isProject = $assignment->parent_type === Project::class;
            $isCompany = $assignment->parent_type === Company::class;

            if (! $parent) {
                continue;
            }
            if ($isCompany && ((int)$parent->id) === $meId) {
                continue;
            }
            if ($isProject && ((int)$parent->company_id) === $meId) {
                continue;
            }

            $assignments[] = [
                'id'           => $assignment->id,
                'name'         => $parent->name ?? 'Unknown',
                'hours_weekly' => $assignment->hours_weekly,
                'project'      => $isProject ? $parent : null,
                'project_id'   => $isProject ? $parent->id : null,
                'project_path' => $isProject ? '/projects/'.$parent->id : '/customers/'.$parent->id,
            ];
        }
        return $assignments;
    }
    public function milestonesInRange(Carbon $startDate, Carbon $endDate) {
        return Milestone::where('user_id', $this->id)
            ->open()
            ->where(function ($query) use ($startDate, $endDate) {
                $query->whereDate('due_at', '>=', $startDate)
                    ->where(function ($q) use ($endDate) {
                        $q->whereDate('started_at', '<=', $endDate)->orWhereNull('started_at');
                    });
            })
            ->with(['project', 'invoiceItems'])
            ->whereHas('project', fn ($q) => $q->whereExternal())
            ->get();
    }
    public function getUnconfiguredMilestones(): array {
        return Milestone::where('user_id', $this->id)
            ->unconfigured()
            ->whereHas('project', fn ($q) => $q->where('is_time_based', false))
            ->with('project')
            ->get()
            ->map(fn ($m) => [
                'id'           => $m->id,
                'name'         => $m->name,
                'project'      => $m->project,
                'project_id'   => $m->project_id,
                'project_name' => $m->project?->name,
                'due_at'       => $m->due_at,
                'started_at'   => $m->started_at,
            ])
            ->toArray();
    }
    public function getAddressBook(): array {
        return app(GetUserAddressBook::class)->execute($this);
    }
    public function getDashboards(): array {
        return json_decode($this->ensureDefaultDashboard());
    }
    public function ensureDefaultDashboard(): string {
        $dashboardParam = $this->param('DASHBOARDS');
        $dashboards     = $dashboardParam->value;
        if (! self::isValidDashboards($dashboards)) {
            $dashboards            = $this->defaultDashboards();
            $dashboardParam->value = $dashboards;
            $dashboardParam->save();
        }
        return $dashboards;
    }
    public function defaultDashboards(): string {
        $cols = array_map(
            fn ($col) => collect($col)
                ->filter(fn ($role) => $role === null || $this->hasRole($role))
                ->map(fn ($_, $widget) => ['widget' => $widget, 'options' => (object)[]])
                ->values()
                ->all(),
            self::DEFAULT_DASHBOARD_WIDGETS
        );
        return json_encode([['title' => 'Dashboard', 'cols' => $cols]]);
    }
    public static function isValidDashboards(mixed $json): bool {
        $dashboards = is_string($json) ? json_decode($json) : null;
        if (! is_array($dashboards)) {
            return false;
        }
        foreach ($dashboards as $dashboard) {
            if (! is_object($dashboard) || ! is_string($dashboard->title ?? null) || ! is_array($dashboard->cols ?? null)) {
                return false;
            }
        }
        return true;
    }
    public static function findByApiToken(string $token): ?static {
        $accessToken = PersonalAccessToken::findToken($token);
        if (! $accessToken || $accessToken->expires_at?->isPast()) {
            return null;
        }
        $user = $accessToken->tokenable;
        return $user instanceof static ? $user : null;
    }
    public function issueApiToken(?CarbonInterface $expiresAt = null): string {
        return $this->createToken(self::API_TOKEN_NAME, ['*'], $expiresAt)->plainTextToken;
    }
    public function issueSessionToken(): string {
        return $this->issueApiToken(now()->addDays(self::SESSION_TOKEN_DAYS));
    }
    public function isLastAdmin(): bool {
        return $this->hasRole('admin') && ! static::role('admin')->whereKeyNot($this->getKey())->exists();
    }
    public function getTimeBasedEmploymentInfo(): ?array {
        return app(TimeBasedEmploymentQuery::class)->getInfo($this);
    }
    public function getTimeBasedEmploymentTable(): ?array {
        return app(TimeBasedEmploymentQuery::class)->getTable($this);
    }
    public function newEloquentBuilder($query) {
        return new UserBuilder($query);
    }
    public function getWorkloadStats(array $workData, array $holidays): array {
        return app(CalculateUserWorkloadStats::class)->execute($this, $workData, $holidays);
    }
    public static function register(array $data): self {
        $firstName  = $data['first_name'] ?? '';
        $familyName = $data['family_name'] ?? '';

        if (! $firstName && ! $familyName && ($data['name'] ?? null)) {
            [$firstName, $familyName] = Vcard::splitName($data['name']);
        }

        $fullName = trim($firstName.' '.$familyName) ?: $data['name'];

        $vcard = new Vcard;
        $vcard->setProperty('FN', $fullName);
        $vcard->setProperty('N', [$familyName, $firstName, '', '', ''], ['charset' => 'utf-8']);
        $vcard->setProperty('EMAIL', $data['email'], ['type' => 'work']);

        $user = static::forceCreate([
            'name'      => $fullName,
            'email'     => $data['email'],
            'password'  => Hash::make($data['password']),
            'vcard'     => $vcard->toVCardString(false),
        ]);

        if (isset($data['employment'])) {
            $emp = $data['employment'];
            $hpd = (float)($emp['hpw'] ?? 40) / 5;
            $user->assignWorkingHours(
                ['mo' => $hpd, 'tu' => $hpd, 'we' => $hpd, 'th' => $hpd, 'fr' => $hpd, 'sa' => 0, 'su' => 0],
                $emp['type'] ?? UserEmployment::DEFAULT_TYPE,
                $emp['started_at'] ?? null,
            );
        }
        return $user;
    }
    public static function seedAdmin(): ?self {
        return static::where('email', config('services.admin.email'))->first();
    }
    public static function findByEmailIgnoringCase(string $email): ?self {
        return static::whereRaw('LOWER(email) = ?', [mb_strtolower(trim($email))])->first();
    }
    public static function isSeedAdminRetired(): bool {
        return (bool)Param::get('SYS_SEED_ADMIN_RETIRED')->value;
    }
    public function isSeedAdmin(): bool {
        return $this->getRawOriginal('email') === config('services.admin.email') && ! self::isSeedAdminRetired();
    }
    public function retireSeedAdmin(): void {
        $this->password = Hash::make(Str::random(64));
        $this->save();
        $this->tokens()->delete();
        $this->retire();
        Param::put('SYS_SEED_ADMIN_RETIRED', 1);
    }
    public function retire(): void {
        $this->employments->each(fn (UserEmployment $employment) => $employment->update(['is_active' => false]));
        $this->syncRoles([]);
    }
    public function assignWorkingHours(array $hours, string $type = UserEmployment::DEFAULT_TYPE, ?string $startedAt = null): UserEmployment {
        $employment = $this->activeEmployment ?? new UserEmployment([
            'user_id'       => $this->id,
            'description'   => $type,
            'is_time_based' => in_array($type, UserEmployment::TIME_BASED_TYPES),
            'started_at'    => $startedAt ?? now()->format('Y-m-d'),
            'is_active'     => true,
        ]);
        $employment->fill($hours)->save();
        $this->setRelation('activeEmployment', $employment);
        return $employment;
    }
    public function clearCurrentFocus(): void {
        $this->update(self::nullPoly('current_focus'));
    }
    public function hasValidVacationGrant(): bool {
        return $this->vacation_grants()->unexpired()->exists();
    }
    public function currentVacationGrant(): ?VacationGrant {
        return $this->vacation_grants()->unexpired()->latest()->first();
    }
    public function grantVacationDays(float $days): VacationGrant {
        $year = now()->year;
        return VacationGrant::updateOrCreate(
            ['user_id' => $this->id, 'name' => 'Urlaubsanspruch '.$year],
            [
                'amount'     => $days * ($this->activeEmployment?->averageHoursPerWorkday() ?? 8),
                'expires_at' => Carbon::create($year + 1, 3, 31),
            ],
        );
    }
}
