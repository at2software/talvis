import { of } from 'rxjs';
import '@app/nx/nx.static';
import { nx, setNxBridge, type NxBridge } from '@models/_core/nx-bridge';
import { Assignee } from '@models/assignee/assignee.model';
import { getAssigneeActions } from '@models/assignee/assignee.actions';
import type { NxAction } from '@models/_core/nx.actions';

const CHANGE = 'change role to...';
const ADD = 'add role...';
const REMOVE = 'remove role...';

const ROLES = [
    { id: 1, name: 'project manager' },
    { id: 2, name: 'developer' },
    { id: 3, name: 'customer' },
    { id: 4, name: 'external contributor' },
];

// Specs share one module graph (no isolation), so the real bridge must be back for the next spec file.
const originalBridge = nx();
afterEach(() => {
    setNxBridge(originalBridge);
    vi.restoreAllMocks();
});

const bridgeGlobal = (isProjectManager: boolean) =>
    setNxBridge(Object.create(originalBridge, {
        global: {
            value: {
                user: { hasRole: (role: string) => isProjectManager && role === 'project_manager' },
                assignment_roles: ROLES,
            },
        },
    }) as NxBridge);

const assignee = (isUser: boolean, role_ids: number[]) => {
    const self = Assignee.fromJson({ id: '7', role_ids });
    vi.spyOn(self, 'isUser').mockReturnValue(isUser);
    return self;
};
const action = (self: Assignee, title: string): NxAction | undefined => getAssigneeActions(self).find((_) => _.title === title);
const visible = (self: Assignee, title: string): boolean => {
    const found = action(self, title);
    return !!found && (found.on ? found.on() : true);
};
const offered = (self: Assignee): string[] => (action(self, CHANGE)!.children as () => NxAction[])().map((_) => _.title as string);

describe('change role action of assignees', () => {
    it('is visible only for project managers', () => {
        bridgeGlobal(true);
        expect(visible(assignee(true, [2]), CHANGE)).toBe(true);
        bridgeGlobal(false);
        expect(visible(assignee(true, [2]), CHANGE)).toBe(false);
    });

    it('keeps add and remove role', () => {
        bridgeGlobal(true);
        const self = assignee(true, [2]);
        expect(visible(self, ADD)).toBe(true);
        expect(visible(self, REMOVE)).toBe(true);
    });

    it('omits contact-only roles for users', () => {
        bridgeGlobal(true);
        expect(offered(assignee(true, [1, 2]))).toEqual(['project manager', 'developer']);
    });

    it('offers contact-only roles for company contacts', () => {
        bridgeGlobal(true);
        expect(offered(assignee(false, []))).toEqual(['project manager', 'developer', 'customer', 'external contributor']);
    });

    it('omits the role the assignee already has as its only role', () => {
        bridgeGlobal(true);
        expect(offered(assignee(true, [2]))).toEqual(['project manager']);
    });

    it('replaces all roles with the chosen one', () => {
        bridgeGlobal(true);
        const self = assignee(true, [1, 2]);
        const update = vi.spyOn(self, 'update').mockReturnValue(of(self));
        const developer = (action(self, CHANGE)!.children as () => NxAction[])().find((_) => _.title === 'developer')!;

        developer.action!();

        expect(update).toHaveBeenCalledWith({ role_ids: [2] });
    });
});
