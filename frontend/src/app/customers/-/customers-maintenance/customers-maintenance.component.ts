import { ChangeDetectionStrategy, Component, inject } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { RouterModule } from '@angular/router';
import { NgbTooltipModule } from '@ng-bootstrap/ng-bootstrap';
import { CustomersMaintenanceFilterService } from './customers-maintenance-filter.service';

@Component({
    selector: 'customers-maintenance',
    templateUrl: './customers-maintenance.component.html',
    imports: [RouterModule, FormsModule, NgbTooltipModule],
    changeDetection: ChangeDetectionStrategy.OnPush,
})
export class CustomersMaintenanceComponent {
    filter = inject(CustomersMaintenanceFilterService);
}
