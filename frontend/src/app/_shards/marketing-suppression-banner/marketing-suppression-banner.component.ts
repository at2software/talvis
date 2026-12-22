import { Component, inject, input } from '@angular/core';
import { RouterLink } from '@angular/router';
import { DatePipe } from '@angular/common';
import { MarketingSuppression } from '@models/marketing/marketing-suppression.model';
import { FileService } from '@models/file/file.service';

@Component({
    selector: 'marketing-suppression-banner',
    templateUrl: './marketing-suppression-banner.component.html',
    imports: [RouterLink, DatePipe],
})
export class MarketingSuppressionBannerComponent {
    #files = inject(FileService);

    readonly suppressions = input<MarketingSuppression[] | null | undefined>([]);

    download(suppression: MarketingSuppression) {
        if (suppression.file) this.#files.download(suppression.file);
    }
}
