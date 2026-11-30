import { McpServer } from '@modelcontextprotocol/sdk/server/mcp.js';
import type { CallToolResult } from '@modelcontextprotocol/sdk/types.js';
import { z } from 'zod';
import { LoginRequiredError } from './auth.js';
import { TalvisApiError, type TalvisClient } from './talvis-client.js';
import { mergeCompanyCard, mergeContactCard } from './vcard.js';

type Json = Record<string, unknown>;

const QUOTE_STAGE = 0;
const ITEM_TYPES = { default: 0, optional: 2, discount: 11, header: 20 } as const;
const ITEM_TYPE_NAMES = Object.fromEntries(Object.entries(ITEM_TYPES).map(([name, value]) => [value, name]));

const companyId = z.number().int().positive().describe('TALVIS company ID');
const projectId = z.number().int().positive().describe('TALVIS project ID');
const date = z.string().regex(/^\d{4}-\d{2}-\d{2}$/).describe('Date as YYYY-MM-DD');

const companyFields = {
    street: z.string().optional().describe('Street and house number'),
    zip: z.string().optional(),
    city: z.string().optional(),
    country: z.string().length(2).optional().describe('ISO 3166-1 alpha-2, e.g. DE, AT, CH'),
    website: z.string().optional().describe('Full URL incl. https://; added if not present yet'),
    email: z.string().optional().describe('General company e-mail; added if not present yet'),
    phone: z.string().optional().describe('Main phone number; added if not present yet'),
    vat_id: z.string().optional().describe('VAT ID, e.g. DE123456789'),
    commercial_register: z.string().optional().describe('German Handelsregister only, format TYPE|NUMBER|COURT without spaces, e.g. HRB|12345|München. Never put foreign registers here.'),
    managing_director: z.string().optional(),
    invoice_email: z.string().optional().describe('Address invoices are sent to, if different from the general e-mail'),
};

const projectFields = {
    description: z.string().optional().describe('Project description (HTML allowed)'),
    due_at: date.optional().describe('Planned delivery date, YYYY-MM-DD'),
    deadline_at: date.optional().describe('Hard deadline, YYYY-MM-DD'),
    remind_at: date.optional().describe('Follow-up reminder for the project manager, YYYY-MM-DD'),
    lead_probability: z.number().min(0).max(1).optional().describe('Win probability as fraction, e.g. 0.6 for 60 %'),
    product_id: z.number().int().positive().optional().describe('Default product (see talvis_list_products)'),
    po_number: z.string().optional().describe("Customer's purchase order number"),
    is_time_based: z.boolean().optional().describe('Billed by time spent instead of fixed price'),
};

const itemFields = {
    text: z.string().describe('Item text shown on the quote; first line is the title, further lines the description (HTML allowed)'),
    qty: z.number().describe('Quantity'),
    price: z.number().describe('Net unit price in EUR'),
    unit_name: z.string().optional().describe('Unit, e.g. "h", "PT", "Stk.", "pauschal". "%" makes the item a percentage of the other items.'),
    type: z.enum(['default', 'optional', 'header', 'discount']).optional().describe('header = section title (qty 1, price 0); optional = listed but not summed; default if omitted'),
    product_id: z.number().int().positive().optional().describe('Product the item belongs to (see talvis_list_products)'),
    discount: z.number().min(0).max(100).optional().describe('Item discount in percent'),
};

const pick = (source: unknown, keys: string[]): Json => {
    const object = (source ?? {}) as Json;
    return Object.fromEntries(keys.filter((key) => object[key] !== undefined && object[key] !== null).map((key) => [key, object[key]]));
};

const list = (payload: unknown): Json[] => {
    if (Array.isArray(payload)) return payload;
    if (!payload || typeof payload !== 'object') return [];
    const { data } = payload as { data?: unknown };
    return Array.isArray(data) ? data : (Object.values(payload) as Json[]);
};

const defined = (values: Json): Json => Object.fromEntries(Object.entries(values).filter(([, value]) => value !== undefined));

const cardName = (vcard: unknown) =>
    typeof vcard === 'string'
        ? vcard
              .split(/\r?\n/)
              .find((row) => /^FN[;:]/i.test(row))
              ?.replace(/^[^:]*:/, '')
              .trim()
        : undefined;

const stateName =(state: unknown) => (typeof state === 'object' && state !== null ? ((state as Json).name ?? (state as Json).label ?? state) : state);

export function createServer(client: TalvisClient): McpServer {
    const server = new McpServer({ name: 'talvis', version: '0.1.0' });
    const url = (path: unknown) => (typeof path === 'string' ? `${client.appUrl}/${path.replace(/^\/+/, '')}` : undefined);

    const loginRequired = async (reason: string): Promise<CallToolResult> => {
        const login = await client.session.startLogin();
        const text = [
            `${reason} A login has been started.`,
            `Show the user this link as a clickable Markdown link and ask them to confirm the code ${login.code} there: ${login.url}`,
            'Once the user says they confirmed it, call the tool again. The link is valid for a few minutes; calling any tool before that returns the same link.',
        ].join('\n');
        return { content: [{ type: 'text', text }], isError: true };
    };

    const run = async (call: () => Promise<unknown>): Promise<CallToolResult> => {
        try {
            return { content: [{ type: 'text', text: JSON.stringify(await call(), null, 2) }] };
        } catch (error) {
            if (error instanceof LoginRequiredError) {
                return loginRequired(error.message);
            }
            const text = error instanceof TalvisApiError ? `${error.message}\n${JSON.stringify(error.body, null, 2)}` : String(error instanceof Error ? error.message : error);
            return { content: [{ type: 'text', text }], isError: true };
        }
    };

    const companySummary = (company: Json) => ({
        ...pick(company, ['id', 'name', 'customer_number', 'vat_id', 'commercial_register', 'managing_director', 'invoice_email', 'is_key_account', 'vcard']),
        url: url(company.path),
    });

    const projectSummary = (project: Json) => ({
        ...pick(project, ['id', 'name', 'company_id', 'project_id', 'description', 'due_at', 'deadline_at', 'remind_at', 'lead_probability', 'product_id', 'po_number', 'is_time_based', 'net']),
        state: stateName(project.state),
        url: url(project.path),
    });

    const itemSummary = (item: Json) => ({
        ...pick(item, ['id', 'position', 'text', 'qty', 'unit_name', 'price', 'discount', 'net', 'product_id']),
        type: ITEM_TYPE_NAMES[item.type as number] ?? item.type,
    });

    const quoteItems = async (id: number) =>
        list(await client.get(`projects/${id}/invoice-items`))
            .filter((item) => item.stage === QUOTE_STAGE)
            .sort((a, b) => Number(a.position ?? 0) - Number(b.position ?? 0));

    const quote = async (id: number) => {
        const [project, prefix, items] = await Promise.all([
            client.get<Json>(`projects/${id}`),
            client.get<Json>(`projects/${id}/params/PROJECT_PREFIX?fallback=1`),
            quoteItems(id),
        ]);
        return {
            project: projectSummary(project),
            prefix: prefix?.value ?? null,
            prefix_is_default: prefix?.fallback === true,
            items: items.map(itemSummary),
            net_total: items.filter((item) => item.type === ITEM_TYPES.default).reduce((sum, item) => sum + Number(item.net ?? 0), 0),
        };
    };

    const updateCompany = async (id: number, data: Json & { name?: string }) => {
        const company = await client.get<Json>(`companies/${id}`);
        const { name, street, zip, city, country, website, email, phone, ...fields } = data;
        const vcard = mergeCompanyCard(company.vcard as string, { name, street, zip, city, country, website, email, phone } as Record<string, string | undefined>);
        return companySummary(await client.put<Json>(`companies/${id}`, defined({ ...fields, vcard })));
    };

    const updateProject = async (id: number, data: Json) => {
        const fields = defined(data);
        const project = Object.keys(fields).length ? await client.put<Json>(`projects/${id}`, fields) : await client.get<Json>(`projects/${id}`);
        return projectSummary(project);
    };

    const itemPayload = (item: Json) => {
        const { type, ...rest } = item;
        return defined({ ...rest, type: type === undefined ? undefined : ITEM_TYPES[type as keyof typeof ITEM_TYPES] });
    };

    server.registerTool(
        'talvis_search',
        {
            title: 'Search TALVIS',
            description: 'Searches companies (by name, address, phone, e-mail …), their running or prepared projects, people and products. Always search before creating a company or contact to avoid duplicates; try the short company name without legal form, and the domain.',
            inputSchema: {
                query: z.string().min(2),
                types: z.array(z.enum(['Company', 'Contact', 'Product'])).optional().describe('Default: Company (includes prepared/running projects) and Contact'),
            },
            annotations: { readOnlyHint: true },
        },
        ({ query, types }) =>
            run(async () => {
                const results = list(await client.post('search', { query, only: (types ?? ['Company', 'Contact']).join(',') }));
                return results.map((result) => ({
                    class: result.class,
                    ...pick(result, ['id', 'name', 'company_id']),
                    ...(result.company ? { company: pick(result.company, ['id', 'name']) } : {}),
                    ...(result.contact ? { contact: pick(result.contact, ['id', 'name']) } : {}),
                    url: url(result.path),
                }));
            }),
    );

    server.registerTool(
        'talvis_get_company',
        {
            title: 'Get company',
            description: 'Returns a company with its vCard, register data, employees (contacts) and projects.',
            inputSchema: { company_id: companyId },
            annotations: { readOnlyHint: true },
        },
        ({ company_id }) =>
            run(async () => {
                const [company, projects] = await Promise.all([client.get<Json>(`companies/${company_id}`), client.get(`companies/${company_id}/projects`)]);
                return {
                    ...companySummary(company),
                    employees: list(company.employees).map((employee) => ({
                        ...pick(employee, ['id', 'vcard', 'is_retired']),
                        name: cardName((employee.contact as Json | undefined)?.vcard),
                        contact_id: (employee.contact as Json | undefined)?.id,
                    })),
                    projects: list(projects).map(projectSummary),
                };
            }),
    );

    server.registerTool(
        'talvis_create_company',
        {
            title: 'Create company',
            description: 'Creates a company. Search first (talvis_search) and only create it when it does not exist yet.',
            inputSchema: { name: z.string().min(1).describe('Legal name incl. legal form, e.g. "Muster GmbH"'), ...companyFields },
        },
        ({ name, ...data }) =>
            run(async () => {
                const company = await client.post<Json>('companies', { name });
                return updateCompany(company.id as number, { name, ...data });
            }),
    );

    server.registerTool(
        'talvis_update_company',
        {
            title: 'Update company',
            description: 'Updates a company. Address fields replace the main address; website, e-mail and phone are added and never remove existing entries. Only pass fields that should change.',
            inputSchema: { company_id: companyId, name: z.string().optional().describe('New legal name; only when the company really was renamed'), ...companyFields },
            annotations: { idempotentHint: true },
        },
        ({ company_id, ...data }) => run(() => updateCompany(company_id, data)),
    );

    server.registerTool(
        'talvis_add_contact',
        {
            title: 'Add contact person',
            description: 'Adds a person as employee of a company. Check talvis_get_company first whether the person already exists there.',
            inputSchema: {
                company_id: companyId,
                name: z.string().min(1).describe('Full name, e.g. "Dr. Anna Muster"'),
                title: z.string().optional().describe('Job title / role, e.g. "Head of IT"'),
                email: z.string().optional(),
                phone: z.string().optional(),
                mobile: z.string().optional(),
            },
        },
        ({ company_id, name, ...data }) =>
            run(async () => {
                const employee = await client.post<Json>(`companies/${company_id}/employees`, { name });
                const updated = await client.put<Json>(`company_contacts/${employee.id}`, { vcard: mergeContactCard(employee.vcard as string, data) });
                return { ...pick(updated, ['id', 'company_id', 'contact_id', 'vcard']), name };
            }),
    );

    server.registerTool(
        'talvis_create_project',
        {
            title: 'Create project',
            description: 'Creates a project for a company; the logged-in user becomes its project manager. Returns the project with its ID for the quote tools.',
            inputSchema: {
                company_id: companyId,
                name: z.string().min(1).describe('Short project name as it appears on the quote'),
                parent_project_id: projectId.optional().describe('Parent project, for follow-up or sub-projects'),
                ...projectFields,
            },
        },
        ({ company_id, name, parent_project_id, ...data }) =>
            run(async () => {
                const project = await client.post<Json>(`companies/${company_id}/projects`, defined({ name, project_id: parent_project_id }));
                return updateProject(project.id as number, data);
            }),
    );

    server.registerTool(
        'talvis_update_project',
        {
            title: 'Update project',
            description: 'Updates project master data. Only pass fields that should change.',
            inputSchema: { project_id: projectId, name: z.string().optional(), ...projectFields },
            annotations: { idempotentHint: true },
        },
        ({ project_id, ...data }) => run(() => updateProject(project_id, data)),
    );

    server.registerTool(
        'talvis_list_products',
        {
            title: 'List products',
            description: 'Lists active products. Quote items may reference a product, e.g. to separate development from consulting or licences.',
            inputSchema: { query: z.string().optional().describe('Filter by name') },
            annotations: { readOnlyHint: true },
        },
        ({ query }) =>
            run(async () =>
                list(await client.get('products'))
                    .filter((product) => product.is_active !== false && product.is_active !== 0)
                    .filter((product) => !query || String(product.name ?? '').toLowerCase().includes(query.toLowerCase()))
                    .map((product) => pick(product, ['id', 'name', 'item_number', 'time_based'])),
            ),
    );

    server.registerTool(
        'talvis_get_quote',
        {
            title: 'Get quote',
            description: 'Returns the quote of a project: project data, the introduction text (PROJECT_PREFIX) and the quote items in order.',
            inputSchema: { project_id: projectId },
            annotations: { readOnlyHint: true },
        },
        ({ project_id }) => run(() => quote(project_id)),
    );

    server.registerTool(
        'talvis_set_quote_prefix',
        {
            title: 'Set quote introduction',
            description: 'Sets the introduction text of the quote (PROJECT_PREFIX), rendered above the items. HTML: <p>, <div>, <ul>/<li>, <b>, <u>, <br>. Placeholders filled from the project contact: [salutation], [familyName] (e.g. "Sehr geehrte[r] [salutation] [familyName],"); talvis_get_quote shows the default text as a template. Write it for this customer and project in the language and form of address the customer is used to. Pass an empty string to fall back to the default text.',
            inputSchema: { project_id: projectId, html: z.string() },
            annotations: { idempotentHint: true },
        },
        ({ project_id, html }) =>
            run(async () => {
                await client.put(`projects/${project_id}/params/PROJECT_PREFIX`, { value: html.trim() === '' ? null : html });
                return quote(project_id);
            }),
    );

    server.registerTool(
        'talvis_add_quote_items',
        {
            title: 'Add quote items',
            description: 'Appends items to the quote of a project, in the given order. Use header items to group positions.',
            inputSchema: { project_id: projectId, items: z.array(z.object(itemFields)).min(1) },
        },
        ({ project_id, items }) =>
            run(async () => {
                const existing = await quoteItems(project_id);
                let position = existing.reduce((max, item) => Math.max(max, Number(item.position ?? 0)), -1);
                for (const item of items) {
                    position += 1;
                    await client.post('invoice_items', { ...itemPayload(item), project_id, stage: QUOTE_STAGE, position, invoice_id: null });
                }
                return quote(project_id);
            }),
    );

    server.registerTool(
        'talvis_update_quote_item',
        {
            title: 'Update quote item',
            description: 'Changes a single quote item. Only pass fields that should change.',
            inputSchema: {
                item_id: z.number().int().positive(),
                ...Object.fromEntries(Object.entries(itemFields).map(([key, schema]) => [key, schema.optional()])),
            },
            annotations: { idempotentHint: true },
        },
        ({ item_id, ...data }) => run(async () => itemSummary(await client.put<Json>(`invoice_items/${item_id}`, itemPayload(data)))),
    );

    server.registerTool(
        'talvis_delete_quote_item',
        {
            title: 'Delete quote item',
            description: 'Deletes an item from a quote. Refuses items that are already invoiced or not part of a quote.',
            inputSchema: { item_id: z.number().int().positive() },
            annotations: { destructiveHint: true },
        },
        ({ item_id }) =>
            run(async () => {
                const item = await client.get<Json>(`invoice_items/${item_id}`);
                if (item.stage !== QUOTE_STAGE || item.invoice_id || !item.project_id) {
                    throw new Error(`Item ${item_id} is not an open quote item.`);
                }
                await client.delete(`invoice_items/${item_id}`);
                return quote(item.project_id as number);
            }),
    );

    server.registerTool(
        'talvis_reorder_quote_items',
        {
            title: 'Reorder quote items',
            description: 'Sets the order of all quote items of a project. Pass every item ID of the quote exactly once.',
            inputSchema: { project_id: projectId, item_ids: z.array(z.number().int().positive()).min(1) },
            annotations: { idempotentHint: true },
        },
        ({ project_id, item_ids }) =>
            run(async () => {
                const current = (await quoteItems(project_id)).map((item) => item.id as number);
                const missing = current.filter((id) => !item_ids.includes(id));
                const foreign = item_ids.filter((id) => !current.includes(id));
                if (missing.length || foreign.length) {
                    throw new Error(`item_ids must list every quote item once. Missing: [${missing}], not in this quote: [${foreign}]`);
                }
                await client.put('invoice_items/reorder', { order: item_ids });
                return quote(project_id);
            }),
    );

    server.registerPrompt(
        'prepare_in_talvis',
        {
            title: 'Prepare everything in TALVIS',
            description: 'Transfers the result of this conversation into TALVIS: company, contacts, project and quote.',
        },
        () => ({
            messages: [
                {
                    role: 'user',
                    content: {
                        type: 'text',
                        text: [
                            'Prepare everything we discussed in this conversation in TALVIS.',
                            '',
                            '1. Collect from the conversation: customer company (legal name, address, website, VAT ID, Handelsregister), contact persons, project name and description, dates, and the quote (introduction text and items with quantity, unit and net price).',
                            '2. Check TALVIS first: talvis_search for the company (short name and domain) and, if found, talvis_get_company for its contacts and existing projects. Never create duplicates.',
                            '3. Show me a plan before writing anything: what will be created, what will be updated (old → new), the quote introduction and the item table with the net total. List open questions and information that is missing.',
                            '4. Write only after my explicit go: company → contacts → project → introduction → items.',
                            '5. Finish with talvis_get_quote, compare its net total with the plan, and give me the links to the company and the project.',
                        ].join('\n'),
                    },
                },
            ],
        }),
    );

    return server;
}
