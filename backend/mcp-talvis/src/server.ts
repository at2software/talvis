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
const COMPANY_CONTACT_TYPE = 'App\\Models\\CompanyContact';
const MAIN_CONTACT_FLAG = 1;
const QUOTE_VALIDITY = 'QUOTE_VALIDITY_DURATION';
const VAT_CALCULATIONS ={ net: 0, gross: 1 } as const;
const VAT_CALCULATION_NAMES = Object.fromEntries(Object.entries(VAT_CALCULATIONS).map(([name, value]) => [value, name]));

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

const connectionId = z.number().int().positive().describe('TALVIS connection ID (see talvis_list_connections)');

const connectionFields = {
    type: z
        .enum(['customer', 'partner', 'group', 'competitor', 'referral'])
        .describe('Read as "from <type> to": customer = from is a customer of to (a supplier is the reversed customer); group = from belongs to the group of to; referral = from referred to to us; partner and competitor are symmetric.'),
    source: z.enum(['manual', 'research']).describe('manual = stated by the user; research = found through research, then always give source_url'),
    source_url: z.string().url().describe('Page that proves the relation, e.g. the reference list on a company website'),
    verified_at: date.describe('Day the relation was last confirmed, YYYY-MM-DD'),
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
    product_source_id: z.number().int().positive().optional().describe('Product the item is linked to (see talvis_list_products); feeds product and revenue statistics'),
    discount: z.number().min(0).max(100).optional().describe('Item discount in percent'),
    vat_rate: z.number().min(0).max(100).optional().describe('VAT rate in percent, e.g. 19. TALVIS stores 0 when omitted on creation, so always set it for new items: the regular rate for domestic customers, 0 for reverse charge (EU customer with VAT ID) or customers outside the EU.'),
    vat_calculation: z.enum(['net', 'gross']).optional().describe('Whether price is the net or the gross amount; net if omitted'),
};

const MILESTONE_STATES = { todo: 0, in_progress: 1, done: 2 } as const;
const MILESTONE_STATE_NAMES = Object.fromEntries(Object.entries(MILESTONE_STATES).map(([name, value]) => [value, name]));
const APP_TIMEZONE = 'Europe/Berlin';

const milestoneId = z.number().int().positive().describe('TALVIS milestone ID');

const milestoneFields = {
    description: z.string().optional().describe('Plain-text description (stored as the milestone comment, no HTML)'),
    started_at: date.optional().describe('Start date, YYYY-MM-DD; TALVIS uses today if omitted'),
    due_at: date.optional().describe('Due date, YYYY-MM-DD; TALVIS uses today + 7 days if omitted'),
    workload_hours: z.number().min(0).optional().describe('Planned effort in hours (convert person-days with the hours per day agreed for the project)'),
    state: z.enum(['todo', 'in_progress', 'done']).optional().describe('Default todo'),
    user_id: z.number().int().positive().optional().describe('Assigned user; defaults to the logged-in user'),
};

const present = (values: Json): Json => Object.fromEntries(Object.entries(values).filter(([, value]) => value !== undefined && value !== null));

const pick = (source: unknown, keys: string[]): Json => {
    const object = (source ?? {}) as Json;
    return present(Object.fromEntries(keys.map((key) => [key, object[key]])));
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

const localDate = (value: unknown) => (typeof value === 'string' && value ? new Date(value).toLocaleDateString('sv-SE', { timeZone: APP_TIMEZONE }) : null);

const rounded = (value: number | null) => (value === null ? null : Math.round(value * 100) / 100);

const plainTitle = (html: unknown) =>
    String(html ?? '')
        .replace(/<br\s*\/?>|<\/(p|div|li)>/gi, '\n')
        .replace(/<[^>]+>/g, '')
        .replace(/&nbsp;/g, ' ')
        .replace(/&amp;/g, '&')
        .split('\n')
        .map((line) => line.trim())
        .find(Boolean) ?? '';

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

    const suppressionSummary = (entry: Json) => ({
        ...pick(entry, ['target', 'value', 'reason', 'scope', 'effective_at', 'expires_at', 'reference']),
        company: (entry.company as Json | undefined)?.name ?? null,
    });

    const suppressionsOf = (entries: unknown) => list(entries).map(suppressionSummary);

    const suppressionNotice = (entries: Json[]) =>
        entries.length
            ? 'MARKETING SUPPRESSION: this recipient must not be contacted for marketing (scope "all" = no channel at all, "email" = no marketing e-mails). Tell the user and do not plan or draft any outreach.'
            : undefined;

    const suppressionStatus = async (companyIds: number[], companyContactIds: number[]) =>
        companyIds.length || companyContactIds.length
            ? await client.post<{ companies: Record<string, unknown>; company_contacts: Record<string, unknown> }>('marketing-suppressions/status', { company_ids: companyIds, company_contact_ids: companyContactIds })
            : { companies: {}, company_contacts: {} };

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
        ...pick(item, ['id', 'position', 'text', 'qty', 'unit_name', 'price', 'discount', 'net', 'vat_rate', 'gross', 'product_source_id']),
        type: ITEM_TYPE_NAMES[item.type as number] ?? item.type,
        vat_calculation: VAT_CALCULATION_NAMES[item.vat_calculation as number] ?? item.vat_calculation,
    });

    const quoteItems = async (id: number) =>
        list(await client.get(`projects/${id}/invoice-items`))
            .filter((item) => item.stage === QUOTE_STAGE)
            .sort((a, b) => Number(a.position ?? 0) - Number(b.position ?? 0));

    const contactAssignments = async (id: number) => list(await client.get(`projects/${id}/assignees`)).filter((assignment) => assignment.assignee_type === COMPANY_CONTACT_TYPE);

    const recipient = async (project: Json) => {
        const [assignments, company] = await Promise.all([contactAssignments(project.id as number), client.get<Json>(`companies/${project.company_id}`)]);
        const main = assignments.find((assignment) => Number(assignment.flags) & MAIN_CONTACT_FLAG) ?? assignments[0];
        const employee = list(company.employees).find((entry) => entry.id === main?.assignee_id);
        return {
            quote_recipient: main ? { company_contact_id: main.assignee_id, name: cardName((employee?.contact as Json | undefined)?.vcard) ?? cardName(employee?.vcard) } : null,
            invoice_email: company.invoice_email ?? null,
        };
    };

    const quote = async (id: number) => {
        const [project, prefix, validity, items] = await Promise.all([
            client.get<Json>(`projects/${id}`),
            client.get<Json>(`projects/${id}/params/PROJECT_PREFIX?fallback=1`),
            client.get<Json>(`projects/${id}/params/${QUOTE_VALIDITY}`),
            quoteItems(id),
        ]);
        const personalized = (project.personalized ?? {}) as Json;
        return {
            project: projectSummary(project),
            ...(await recipient(project)),
            validity_days: Number(personalized['quote-validity']) || null,
            validity_is_project_specific: !!validity?.value,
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
        const { type, vat_calculation, ...rest } = item;
        return defined({
            ...rest,
            type: type === undefined ? undefined : ITEM_TYPES[type as keyof typeof ITEM_TYPES],
            vat_calculation: vat_calculation === undefined ? undefined : VAT_CALCULATIONS[vat_calculation as keyof typeof VAT_CALCULATIONS],
        });
    };

    server.registerTool(
        'talvis_search',
        {
            title: 'Search TALVIS',
            description: 'Searches companies (by name, address, phone, e-mail …), their running or prepared projects, people and products. Always search before creating a company or contact to avoid duplicates; try the short company name without legal form, and the domain. Each result says whether it is marketing_suppressed.',
            inputSchema: {
                query: z.string().min(2),
                types: z.array(z.enum(['Company', 'Contact', 'Product'])).optional().describe('Default: Company (includes prepared/running projects) and Contact'),
            },
            annotations: { readOnlyHint: true },
        },
        ({ query, types }) =>
            run(async () => {
                const results = list(await client.post('search', { query, only: (types ?? ['Company', 'Contact']).join(',') }));
                const ids = (predicate: (result: Json) => boolean, key: string) => [...new Set(results.filter(predicate).map((result) => Number(result[key])).filter(Boolean))];
                const status = await suppressionStatus(
                    [...ids((result) => result.class === 'Company', 'id'), ...ids((result) => result.class !== 'Company', 'company_id')],
                    ids((result) => result.class === 'CompanyContact', 'id'),
                );
                return results.map((result) => {
                    const suppressions = suppressionsOf(
                        result.class === 'Company' ? status.companies[String(result.id)] : result.class === 'CompanyContact' ? status.company_contacts[String(result.id)] : status.companies[String(result.company_id)],
                    );
                    return {
                        class: result.class,
                        ...pick(result, ['id', 'name', 'company_id']),
                        ...(result.company ? { company: pick(result.company, ['id', 'name']) } : {}),
                        ...(result.contact ? { contact: pick(result.contact, ['id', 'name']) } : {}),
                        marketing_suppressed: suppressions.length > 0,
                        ...(suppressions.length ? { marketing_suppressions: suppressions } : {}),
                        url: url(result.path),
                    };
                });
            }),
    );

    server.registerTool(
        'talvis_check_marketing_address',
        {
            title: 'May we contact this address for marketing?',
            description: 'Checks an e-mail address or domain against the marketing suppression list and recorded e-mail consents. Marketing e-mails need a recorded consent or an existing customer; calls and letters are fine unless a suppression with scope "all" exists.',
            inputSchema: { address: z.string().min(3).describe('E-mail address or domain, e.g. "info@example.com" or "example.com"') },
            annotations: { readOnlyHint: true },
        },
        ({ address }) =>
            run(async () => {
                const result = await client.get<Json>(`marketing-suppressions/check?address=${encodeURIComponent(address)}`);
                const consent = result.consent as Json | null;
                return {
                    address: result.address,
                    marketing_email_allowed: (result.allowed as Json).email,
                    marketing_call_or_letter_allowed: (result.allowed as Json).other,
                    is_existing_customer: result.is_customer,
                    consent: consent ? pick(consent, ['granted_by', 'granted_at', 'method', 'notes']) : null,
                    marketing_suppressions: suppressionsOf(result.suppressions),
                    companies: result.companies,
                };
            }),
    );

    server.registerTool(
        'talvis_get_company',
        {
            title: 'Get company',
            description: 'Returns a company with its vCard, register data, employees (contacts), projects and its marketing suppression status. A suppressed company must not be contacted for marketing.',
            inputSchema: { company_id: companyId },
            annotations: { readOnlyHint: true },
        },
        ({ company_id }) =>
            run(async () => {
                const [company, projects] = await Promise.all([client.get<Json>(`companies/${company_id}`), client.get(`companies/${company_id}/projects`)]);
                const suppressions = suppressionsOf(company.marketing_suppressions);
                return {
                    ...companySummary(company),
                    marketing_suppressed: suppressions.length > 0,
                    marketing_suppressions: suppressions,
                    marketing_notice: suppressionNotice(suppressions),
                    employees: list(company.employees).map((employee) => ({
                        ...pick(employee, ['id', 'vcard', 'is_retired']),
                        name: cardName((employee.contact as Json | undefined)?.vcard),
                        contact_id: (employee.contact as Json | undefined)?.id,
                        marketing_suppressed: list(employee.marketing_suppressions).length > 0,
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
                const updated = await updateCompany(company.id as number, { name, ...data });
                const suppressions = suppressionsOf((await suppressionStatus([company.id as number], [])).companies[String(company.id)]);
                return { ...updated, marketing_suppressions: suppressions, marketing_notice: suppressionNotice(suppressions) };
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
                const suppressions = suppressionsOf(updated.marketing_suppressions);
                return { ...pick(updated, ['id', 'company_id', 'contact_id', 'vcard']), name, marketing_suppressions: suppressions, marketing_notice: suppressionNotice(suppressions) };
            }),
    );

    const connectionSummary = (connection: Json) => ({
        ...pick(connection, ['id', 'type', 'source', 'source_url', 'projects_count']),
        from: pick(connection.company1, ['id', 'name']),
        to: pick(connection.company2, ['id', 'name']),
        verified_at: localDate(connection.verified_at),
    });

    server.registerTool(
        'talvis_list_connections',
        {
            title: 'List company connections',
            description: 'Returns the connections of a company to other companies (its network). Read each as "from <type> to", e.g. from is a customer of to; a connection without type is an untyped link. projects_count is the number of projects recorded on the connection.',
            inputSchema: { company_id: companyId },
            annotations: { readOnlyHint: true },
        },
        ({ company_id }) => run(async () => list(await client.get(`companies/${company_id}/connections`)).map(connectionSummary)),
    );

    server.registerTool(
        'talvis_add_connection',
        {
            title: 'Add company connection',
            description: 'Connects two companies. Both must exist (talvis_search, talvis_create_company). Two companies can have only one connection, whatever its direction: list first and change an existing one with talvis_update_connection.',
            inputSchema: {
                from_company_id: companyId,
                to_company_id: companyId,
                type: connectionFields.type.optional(),
                source: connectionFields.source.optional().describe(`${connectionFields.source.description}. Default manual.`),
                source_url: connectionFields.source_url.optional(),
                verified_at: connectionFields.verified_at.optional(),
            },
        },
        ({ from_company_id, to_company_id, ...data }) =>
            run(async () => connectionSummary(await client.post<Json>('connections', defined({ company1_id: from_company_id, company2_id: to_company_id, ...data })))),
    );

    server.registerTool(
        'talvis_update_connection',
        {
            title: 'Update company connection',
            description: 'Changes a connection between two companies. Only pass fields that should change; null clears type, source_url or verified_at. reverse swaps from and to and is applied on every call that passes it.',
            inputSchema: {
                connection_id: connectionId,
                type: connectionFields.type.nullable().optional(),
                source: connectionFields.source.optional(),
                source_url: connectionFields.source_url.nullable().optional(),
                verified_at: connectionFields.verified_at.nullable().optional(),
                reverse: z.boolean().optional().describe('true swaps the direction, e.g. when customer and supplier were mixed up'),
            },
        },
        ({ connection_id, ...data }) => run(async () => connectionSummary(await client.put<Json>(`connections/${connection_id}`, defined(data)))),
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
        'talvis_set_quote_validity',
        {
            title: 'Set quote validity',
            description: 'Sets how many days the quote of a project is valid, counted from the day the quote document is created ([quote-validity], [quote-valid-until] in the texts). Pass null to fall back to the customer or global default; talvis_get_quote shows the effective value.',
            inputSchema: { project_id: projectId, days: z.number().int().positive().nullable() },
            annotations: { idempotentHint: true },
        },
        ({ project_id, days }) =>
            run(async () => {
                if (days === null) {
                    await client.delete(`projects/${project_id}/params/${QUOTE_VALIDITY}`);
                } else {
                    await client.put(`projects/${project_id}/params/${QUOTE_VALIDITY}`, { value: days });
                }
                return quote(project_id);
            }),
    );

    server.registerTool(
        'talvis_set_recipients',
        {
            title: 'Set quote and invoice recipients',
            description: [
                'Sets who receives the documents of a project.',
                'company_contact_id: the contact person the quote is addressed to (salutation, address block); an employee ID from talvis_get_company of the project customer. TALVIS refuses to create a quote without one.',
                'invoice_email: where invoices of the customer are sent, also required for e-invoices (XRechnung); applies to the whole company, not only this project. Separate several addresses with a semicolon.',
                'Invoices themselves are addressed to the company. Only pass what should change.',
            ].join(' '),
            inputSchema: {
                project_id: projectId,
                company_contact_id: z.number().int().positive().optional().describe('Employee (company contact) ID of the project customer'),
                invoice_email: z.string().optional(),
            },
            annotations: { idempotentHint: true },
        },
        ({ project_id, company_contact_id, invoice_email }) =>
            run(async () => {
                const project = await client.get<Json>(`projects/${project_id}`);
                if (company_contact_id !== undefined) {
                    const company = await client.get<Json>(`companies/${project.company_id}`);
                    if (!list(company.employees).some((employee) => employee.id === company_contact_id)) {
                        throw new Error(`Contact ${company_contact_id} is not an employee of the project customer ${project.company_id}.`);
                    }
                    const existing = (await contactAssignments(project_id)).find((assignment) => assignment.assignee_id === company_contact_id);
                    const assignment = existing ?? (await client.post<Json>(`projects/${project_id}/assignees`, { class: 'company_contact', id: company_contact_id }));
                    await client.put(`projects/${project_id}/set-main-contact`, { assignment_id: assignment.id });
                }
                if (invoice_email !== undefined) {
                    await client.put(`companies/${project.company_id}`, { invoice_email });
                }
                return recipient(project);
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

    const milestoneSummary = (milestone: Json) => ({
        ...pick(milestone, ['id', 'position', 'name', 'workload_hours', 'progress', 'user_id']),
        description: milestone.comments || null,
        started_at: localDate(milestone.started_at),
        due_at: localDate(milestone.due_at),
        state: MILESTONE_STATE_NAMES[milestone.state as number] ?? milestone.state,
        invoice_item_ids: list(milestone.invoice_items).map((item) => item.id),
        depends_on: list(milestone.dependees).map((dependee) => dependee.id),
    });

    const milestones = async (id: number) => {
        const [project, board] = await Promise.all([client.get<Json>(`projects/${id}`), client.get<Json>(`projects/${id}/milestones`)]);
        const projectUrl = url(project.path);
        return {
            project: pick(project, ['id', 'name']),
            url: projectUrl ? `${projectUrl}/milestones` : undefined,
            milestones: list(board.milestones).map(milestoneSummary),
        };
    };

    const milestonePayload = ({ description, state, ...rest }: Json) =>
        defined({ ...rest, comments: description, state: state === undefined ? undefined : MILESTONE_STATES[state as keyof typeof MILESTONE_STATES] });

    server.registerTool(
        'talvis_list_milestones',
        {
            title: 'List milestones',
            description: 'Returns the milestones of a project in board order. invoice_item_ids are the quote items linked to the milestone; time booked on them drives its progress.',
            inputSchema: { project_id: projectId },
            annotations: { readOnlyHint: true },
        },
        ({ project_id }) => run(() => milestones(project_id)),
    );

    server.registerTool(
        'talvis_add_milestones',
        {
            title: 'Add milestones',
            description: 'Appends milestones to a project, in the given order. All or nothing: if one fails, the ones already created in this call are deleted again. Creates exactly what it gets; list first to avoid duplicates.',
            inputSchema: {
                project_id: projectId,
                milestones: z.array(z.object({ name: z.string().min(1), ...milestoneFields })).min(1),
            },
        },
        ({ project_id, milestones: entries }) =>
            run(async () => {
                const created: number[] = [];
                try {
                    for (const entry of entries) {
                        const { comments, user_id, ...fields } = milestonePayload(entry);
                        const milestone = await client.post<Json>(`projects/${project_id}/milestones`, fields);
                        created.push(milestone.id as number);
                        const later = defined({ comments, user_id });
                        if (Object.keys(later).length) {
                            await client.put(`milestones/${milestone.id}`, later);
                        }
                    }
                } catch (error) {
                    const rollback = await Promise.allSettled(created.map((id) => client.delete(`milestones/${id}`)));
                    const leftover = created.filter((_, index) => rollback[index].status === 'rejected');
                    if (leftover.length && error instanceof Error) {
                        error.message += ` Rollback failed for milestones [${leftover}]; delete them manually.`;
                    }
                    throw error;
                }
                return milestones(project_id);
            }),
    );

    server.registerTool(
        'talvis_update_milestone',
        {
            title: 'Update milestone',
            description: 'Changes a single milestone. Only pass fields that should change. position reorders it on the board (0 = first; other milestones keep their positions).',
            inputSchema: {
                milestone_id: milestoneId,
                name: z.string().min(1).optional(),
                ...milestoneFields,
                position: z.number().int().min(0).optional(),
            },
            annotations: { idempotentHint: true },
        },
        ({ milestone_id, ...data }) =>
            run(async () => {
                const milestone = await client.put<Json>(`milestones/${milestone_id}`, milestonePayload(data));
                return milestones(milestone.project_id as number);
            }),
    );

    server.registerTool(
        'talvis_delete_milestone',
        {
            title: 'Delete milestone',
            description: 'Deletes a milestone and removes its dependencies and quote item links (the quote items themselves stay).',
            inputSchema: { milestone_id: milestoneId },
            annotations: { destructiveHint: true },
        },
        ({ milestone_id }) =>
            run(async () => {
                const milestone = await client.get<Json>(`milestones/${milestone_id}`);
                await client.delete(`milestones/${milestone_id}`);
                return milestones(milestone.project_id as number);
            }),
    );

    const estimates = async (id: number) => {
        const [project, items, stats] = await Promise.all([
            client.get<Json>(`projects/${id}`),
            client.get(`projects/${id}/invoice-items/estimation`),
            client.get<Json>(`projects/${id}/invoice-items/stats`),
        ]);
        const estimators = list(stats?.predictions).map((entry) => ({
            id: entry.user_id as number,
            name: (entry.user as Json | undefined)?.name as string | undefined,
            items_estimated: Number(entry.total ?? 0),
        }));
        const nameOf = (userId: unknown) => estimators.find((user) => user.id === userId)?.name ?? `user ${userId}`;
        const projectUrl = url(project.path);
        const totals: Record<string, { quoted: number; mean: number; by_user: Record<string, number> }> = {};

        const rows = list(items)
            .filter((item) => Number(item.type) < ITEM_TYPES.discount)
            .sort((a, b) => Number(a.position ?? 0) - Number(b.position ?? 0))
            .map((item) => {
                const given = list(item.predictions).filter((prediction) => prediction.qty !== null && prediction.qty !== undefined);
                const values = given.map((prediction) => Number(prediction.qty));
                const mean = values.length ? values.reduce((sum, value) => sum + value, 0) / values.length : null;
                const stddev = mean === null ? null : Math.sqrt(values.reduce((sum, value) => sum + (value - mean) ** 2, 0) / values.length);
                const qty = Number(item.qty ?? 0);
                const bookedHours = Number(item.foci_sum_duration ?? 0);
                const unit = String(item.unit_name ?? '');

                if (item.type === ITEM_TYPES.default) {
                    const total = (totals[unit] ??= { quoted: 0, mean: 0, by_user: {} });
                    total.quoted += qty;
                    total.mean += mean ?? 0;
                    for (const prediction of given) {
                        const name = nameOf(prediction.user_id);
                        total.by_user[name] = (total.by_user[name] ?? 0) + Number(prediction.qty);
                    }
                }

                return present({
                    id: item.id,
                    position: item.position,
                    title: plainTitle(item.text),
                    type: ITEM_TYPE_NAMES[item.type as number] ?? item.type,
                    unit,
                    quoted_qty: qty,
                    estimates: given.map((prediction) => ({ user: nameOf(prediction.user_id), qty: Number(prediction.qty) })),
                    missing: estimators.filter((user) => !given.some((prediction) => prediction.user_id === user.id)).map((user) => user.name),
                    mean: rounded(mean),
                    min: values.length ? Math.min(...values) : null,
                    max: values.length ? Math.max(...values) : null,
                    stddev: rounded(stddev),
                    spread: mean ? rounded((stddev ?? 0) / mean) : null,
                    quoted_to_mean: mean ? rounded(qty / mean) : null,
                    booked_hours: bookedHours ? rounded(bookedHours) : null,
                    booked_qty: bookedHours && item.progress ? rounded(Number(item.progress) * qty) : null,
                });
            });

        return {
            project: { ...pick(project, ['id', 'name', 'is_time_based']), state: stateName(project.state) },
            url: projectUrl ? `${projectUrl}/planning` : undefined,
            estimators,
            items: rows,
            totals_by_unit: Object.fromEntries(
                Object.entries(totals).map(([unit, total]) => [
                    unit,
                    { quoted: rounded(total.quoted), mean: rounded(total.mean), by_user: Object.fromEntries(Object.entries(total.by_user).map(([name, sum]) => [name, rounded(sum)])) },
                ]),
            ),
        };
    };

    server.registerTool(
        'talvis_get_estimates',
        {
            title: 'Get team estimates',
            description: [
                "Returns the team's effort estimates for the quote items of a project, as entered on the project's planning page.",
                'Per item: each estimate (same unit as the item), who has not estimated it yet, mean/min/max/stddev, spread (stddev / mean; high = the team disagrees, the scope is probably unclear),',
                'quoted_to_mean (quoted qty / mean estimate; below 1 = the quote is lower than the team expects) and, once work started, booked_hours and booked_qty (booked time in the item unit).',
                'Fields without a value are left out, as are headers and discounts; totals_by_unit sums only regular (non-optional) items. Use talvis_get_quote for the full item texts.',
            ].join(' '),
            inputSchema: { project_id: projectId },
            annotations: { readOnlyHint: true },
        },
        ({ project_id }) => run(() => estimates(project_id)),
    );

    server.registerTool(
        'talvis_get_estimation_accuracy',
        {
            title: 'Get estimation accuracy',
            description: [
                'Returns how well each employee estimated in the past two years, per month of estimation, from successfully finished projects.',
                'bias_factor = booked hours / estimated hours per item: 1 = exact, above 1 = underestimated, below 1 = overestimated.',
                '"focused" counts only time booked on the item, "unfocused" scales it up by the project time booked without an item.',
                'Needs the role hr or project_manager.',
            ].join(' '),
            inputSchema: {},
            annotations: { readOnlyHint: true },
        },
        () => run(async () => list(await client.get('stats/prediction-accuracy')).filter((user) => list(user.monthly_accuracy).length)),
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
                            '1. Collect from the conversation: customer company (legal name, address, website, VAT ID, Handelsregister), contact persons (and which one receives the quote), invoice e-mail, project name and description, dates, and the quote (introduction text and items with quantity, unit and net price).',
                            '2. Check TALVIS first: talvis_search for the company (short name and domain) and, if found, talvis_get_company for its contacts and existing projects. Never create duplicates.',
                            '3. Show me a plan before writing anything: what will be created, what will be updated (old → new), the quote introduction and the item table with the net total. List open questions and information that is missing.',
                            '4. Write only after my explicit go: company → contacts → project → recipients (talvis_set_recipients) → introduction → items.',
                            '5. Finish with talvis_get_quote, compare its net total with the plan, and give me the links to the company and the project.',
                        ].join('\n'),
                    },
                },
            ],
        }),
    );

    return server;
}
