import { NxAction } from '@models/_core/nx.actions';
import { nx } from '@models/_core/nx-bridge';
import { ContactList } from './contact-list.model';

export function getContactListActions(self: ContactList): NxAction[] {
    return [
        { title: $localize`:@@i18n.common.open:open`, doubleClick: true, action: () => self.navigateTo(self.frontendUrl()) },
        nx().deleteAction(self, $localize`:@@i18n.contactLists.reallyDelete:really delete this list? The contacts themselves are kept.`),
    ];
}
