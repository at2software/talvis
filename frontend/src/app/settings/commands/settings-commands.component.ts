import { ChangeDetectionStrategy, Component, computed, inject, signal } from '@angular/core';
import { DatePipe } from '@angular/common';
import { NgbTooltipModule } from '@ng-bootstrap/ng-bootstrap';
import { SearchService } from '@models/search.service';
import { SpinnerComponent } from '@shards/spinner/spinner.component';
import { Dictionary } from '@constants/constants';
import { modelResource } from '@models/http/model-resource';
import { ConfirmationService } from '@app/_modals/modal-confirm/confirmation.service';
import { COMMAND_DESCRIPTIONS } from './settings-commands.descriptions';

type CommandGroup = 'recompute' | 'billing' | 'sync' | 'machine_learning' | 'maintenance';

interface CommandSchedule {
    cron: string;
    args: string;
}

interface Command {
    name: string;
    description: string;
    group: CommandGroup;
    run: 'direct' | 'confirm' | 'never';
    schedules: CommandSchedule[];
}

interface CommandExecution {
    success: boolean;
    exit_code?: number;
    output?: string;
    error?: string;
    command: string;
    executed_at?: string;
}

const GROUPS: { key: CommandGroup; label: string; icon: string }[] = [
    { key: 'recompute', label: $localize`:@@i18n.commands.groupRecompute:recalculate`, icon: 'refresh' },
    { key: 'billing', label: $localize`:@@i18n.commands.groupBilling:finance`, icon: 'account_balance' },
    { key: 'sync', label: $localize`:@@i18n.commands.groupSync:notifications & sync`, icon: 'sync' },
    { key: 'machine_learning', label: $localize`:@@i18n.commands.groupMachineLearning:machine learning`, icon: 'model_training' },
    { key: 'maintenance', label: $localize`:@@i18n.commands.groupMaintenance:maintenance & setup`, icon: 'build' },
];

const CRON_LABELS: Dictionary<string> = {
    '* * * * *': $localize`:@@i18n.commands.everyMinute:every minute`,
    '*/5 * * * *': $localize`:@@i18n.commands.every5Minutes:every 5 minutes`,
    '*/10 * * * *': $localize`:@@i18n.commands.every10Minutes:every 10 minutes`,
    '*/30 * * * *': $localize`:@@i18n.commands.every30Minutes:every 30 minutes`,
    '0 * * * *': $localize`:@@i18n.commands.hourly:hourly`,
    '0 0 * * *': $localize`:@@i18n.commands.daily:daily`,
    '0 0 * * 0': $localize`:@@i18n.commands.weekly:weekly`,
    '0 0 1 * *': $localize`:@@i18n.commands.monthly:monthly`,
};

const scheduleTone = (cron: string): string => {
    const [minute, hour, dayOfMonth, , dayOfWeek] = cron.split(' ');
    if (minute.startsWith('*')) return 'text-danger';
    if (hour === '*') return 'text-warning';
    if (dayOfMonth === '*' && dayOfWeek === '*') return 'text-success';
    if (dayOfWeek !== '*') return 'text-info';
    return 'text-muted';
};

const scheduleBadge = ({ cron, args }: CommandSchedule) => {
    const dailyAt = cron.match(/^(\d+) (\d+) \* \* \*$/);
    const time = dailyAt ? `${dailyAt[2].padStart(2, '0')}:${dailyAt[1].padStart(2, '0')}` : '';
    const label = CRON_LABELS[cron] ?? (dailyAt ? $localize`:@@i18n.commands.dailyAt:daily at ${time}` : cron);
    return { label: args ? `${label} (${args})` : label, tone: scheduleTone(cron) };
};

const RUN_ORDER = { direct: 0, confirm: 1, never: 2 };

@Component({
    selector: 'settings-commands',
    templateUrl: './settings-commands.component.html',
    imports: [DatePipe, SpinnerComponent, NgbTooltipModule],
    changeDetection: ChangeDetectionStrategy.OnPush,
})
export class SettingsCommandsComponent {
    #searchService = inject(SearchService);
    #confirm = inject(ConfirmationService);
    #executing = signal<Set<string>>(new Set());
    #executionResults = signal<Dictionary<CommandExecution>>({});

    readonly #commands = modelResource<Command[]>(() => this.#searchService.getCommands());
    readonly loading = this.#commands.isLoading;
    readonly groups = computed(() => {
        const commands = (this.#commands.value() ?? []).map((_) => ({ ..._, description: COMMAND_DESCRIPTIONS[_.name] ?? _.description, schedule: _.schedules.map(scheduleBadge) }));
        return GROUPS.map((group) => ({
            ...group,
            commands: commands.filter((_) => _.group === group.key).sort((a, b) => RUN_ORDER[a.run] - RUN_ORDER[b.run] || a.name.localeCompare(b.name)),
        })).filter((_) => _.commands.length);
    });

    async executeCommand(command: Command) {
        if (command.run === 'confirm') {
            const description = COMMAND_DESCRIPTIONS[command.name] ?? command.description;
            const confirmed = await this.#confirm.ask({
                title: $localize`:@@i18n.commands.confirmTitle:run command?`,
                message: $localize`:@@i18n.commands.confirmMessage:${command.name} will run now. Effect: ${description}`,
            });
            if (!confirmed) return;
        }
        this.#executing.update((s) => new Set(s).add(command.name));
        this.clearResult(command.name);
        this.#searchService.executeCommand(command.name).subscribe((result) => {
            this.#executionResults.update((r) => ({ ...r, [command.name]: result }));
            this.#executing.update((s) => { const n = new Set(s); n.delete(command.name); return n; });
        });
    }

    isExecuting = (commandName: string) => this.#executing().has(commandName);
    getExecutionResult = (commandName: string) => this.#executionResults()[commandName];
    clearResult = (commandName: string) => this.#executionResults.update((r) => { const n = { ...r }; delete n[commandName]; return n; });
}
