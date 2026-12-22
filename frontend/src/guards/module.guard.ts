import { inject } from '@angular/core';
import { CanActivateFn, Router } from '@angular/router';
import { map, take } from 'rxjs';
import { GlobalService } from '@models/global.service';
import { ModuleKey } from '@constants/modules';

export const moduleGuard =
    (key: ModuleKey): CanActivateFn =>
    () => {
        const global = inject(GlobalService);
        const router = inject(Router);
        return global.init.pipe(
            take(1),
            map(() => global.moduleEnabled(key) || router.createUrlTree(['/dashboard'])),
        );
    };
