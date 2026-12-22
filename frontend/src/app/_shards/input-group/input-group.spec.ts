import { renderComponent } from '@testing/component-test';
import { Param } from '@models/param/param.model';
import { InputGroupComponent } from './input-group.component';
import { InputSettingsGroupComponent } from './input-settings-group.component';

const placeholderOf = (element: HTMLElement) => element.querySelector('input')!.getAttribute('placeholder') ?? element.querySelector('input')!.placeholder;

describe('settings input placeholders', () => {
    const object = Param.fromJson({ key: 'ME_FAX', value: '' });

    it.each([undefined, 'e.g. 42'])('shows %s without printing undefined', (placeholder) => {
        const plain = renderComponent(InputGroupComponent, { inputs: { object, key: 'value', placeholder } });
        const setting = renderComponent(InputSettingsGroupComponent, { inputs: { object, id: 'ME_FAX', placeholder } });
        expect(placeholderOf(plain.nativeElement)).toBe(placeholder ?? '');
        expect(placeholderOf(setting.nativeElement)).toBe(placeholder ?? '');
    });
});
