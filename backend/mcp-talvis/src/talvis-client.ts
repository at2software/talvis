import { LoginRequiredError, type OidcSession } from './auth.js';

type Method = 'GET' | 'POST' | 'PUT' | 'DELETE';

export class TalvisApiError extends Error {
    constructor(
        readonly status: number,
        readonly body: unknown,
    ) {
        const message = typeof body === 'object' && body !== null && 'message' in body ? String((body as { message: unknown }).message) : `HTTP ${status}`;
        super(`TALVIS answered ${status}: ${message}`);
    }
}

export class TalvisClient {
    readonly baseUrl: string;
    readonly appUrl: string;

    constructor(
        baseUrl: string,
        readonly session: OidcSession,
    ) {
        this.baseUrl = baseUrl.replace(/\/+$/, '');
        this.appUrl = this.baseUrl.replace(/\/backend\/api$/, '');
    }

    async request<T = unknown>(method: Method, path: string, body?: unknown): Promise<T> {
        let response = await this.#send(method, path, body, await this.session.accessToken());
        if (this.#unauthenticated(response)) {
            response = await this.#send(method, path, body, (await this.session.refresh()).access_token);
            if (this.#unauthenticated(response)) {
                throw new LoginRequiredError('TALVIS rejected the login.');
            }
        }
        const text = await response.text();
        const payload: unknown = text ? JSON.parse(text) : null;
        if (!response.ok) {
            throw new TalvisApiError(response.status, payload);
        }
        return payload as T;
    }

    get = <T = unknown>(path: string) => this.request<T>('GET', path);
    post = <T = unknown>(path: string, body?: unknown) => this.request<T>('POST', path, body ?? {});
    put = <T = unknown>(path: string, body?: unknown) => this.request<T>('PUT', path, body ?? {});
    delete = <T = unknown>(path: string) => this.request<T>('DELETE', path);

    #send(method: Method, path: string, body: unknown, token: string): Promise<Response> {
        return fetch(`${this.baseUrl}/${path.replace(/^\/+/, '')}`, {
            method,
            redirect: 'manual',
            headers: {
                Accept: 'application/json',
                Authorization: `Bearer ${token}`,
                ...(body === undefined ? {} : { 'Content-Type': 'application/json' }),
            },
            body: body === undefined ? undefined : JSON.stringify(body),
        });
    }

    #unauthenticated(response: Response): boolean {
        return response.status === 401 || (response.status >= 300 && response.status < 400);
    }
}
