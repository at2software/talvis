import { ChangeDetectionStrategy, Component, effect, inject, input, model } from '@angular/core';
import { Serializable } from '@models/_core/serializable';
import { GlobalService } from '@models/global.service';
import { Param } from '@models/param/param.model';
import { FormsModule } from '@angular/forms';

@Component({
    changeDetection: ChangeDetectionStrategy.OnPush,
    selector: 'input-switch-group',
    templateUrl: 'input-switch.component.html',
    imports: [FormsModule],
})
export class InputSwitchGroupComponent {
    object = input<Serializable | undefined>();
    key = input<string>('');
    default = model<number>(0);
    disabled = input(false);
    global = input(false);
    #global = inject(GlobalService);
    #initialized = false;

    constructor() {
        effect(() => {
            const object = this.object();
            const key = this.key();
            if (this.#initialized || (!object && !this.global())) return;
            const p = object ? object.getParam(key) : this.#global.setting(key);
            if (p !== undefined) {
                this.default.set(parseInt(p));
            }
            this.#initialized = true;
        });
    }
    getPath = () => (this.object() ? this.object()?.getParamPath(this.key()) : this.key());
    onChange() {
        const object = this.object();
        const key = this.key();
        if (object) {
            object.params![key] = this.default();
            object.updateParam(key, { value: this.default() ? 1 : 0 }).subscribe();
        } else if (this.global()) {
            const value = this.default() ? 1 : 0;
            Param.write(key, value).subscribe(() => (this.#global.settings[key] = value));
        } else {
            console.warn('not implemented yet');
        }
    }
}
