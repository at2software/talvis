import { createHash, randomBytes } from 'node:crypto';
import { mkdir, readFile, rm, writeFile } from 'node:fs/promises';
import { homedir } from 'node:os';
import { join } from 'node:path';

export interface OidcConfig {
    issuer: string;
    clientId: string;
}

interface Credentials {
    access_token: string;
    refresh_token: string;
    expires_at: number;
}

interface TokenResponse {
    access_token: string;
    refresh_token: string;
    expires_in: number;
}

interface Discovery {
    token_endpoint: string;
    device_authorization_endpoint?: string;
}

const EXPIRY_MARGIN_MS = 30_000;
const CREDENTIALS_DIR = join(homedir(), '.talvis-mcp');

export interface PendingLogin {
    url: string;
    code: string;
    expiresAt: number;
    done: Promise<void>;
}

export class LoginRequiredError extends Error {}

const sleep = (ms: number) => new Promise((resolve) => setTimeout(resolve, ms));

export class OidcSession {
    readonly #config: OidcConfig;
    readonly #file: string;
    #discovery?: Discovery;
    #refreshing?: Promise<Credentials>;
    #pending?: PendingLogin;

    constructor(config: OidcConfig) {
        this.#config = { ...config, issuer: config.issuer.replace(/\/+$/, '') };
        const key = `${this.#config.issuer}|${this.#config.clientId}`.replace(/[^a-z0-9]+/gi, '_');
        this.#file = join(CREDENTIALS_DIR, `${key}.json`);
    }

    async accessToken(): Promise<string> {
        const credentials = await this.#load();
        if (credentials.expires_at - EXPIRY_MARGIN_MS > Date.now()) {
            return credentials.access_token;
        }
        return (await this.refresh()).access_token;
    }

    async refresh(): Promise<Credentials> {
        this.#refreshing ??= this.#refresh().finally(() => (this.#refreshing = undefined));
        return this.#refreshing;
    }

    async login(print: (line: string) => void): Promise<void> {
        const login = await this.startLogin();
        print(`Open ${login.url}`);
        print(`and confirm the code ${login.code}.`);
        await login.done;
        print(`Logged in. Credentials stored in ${this.#file}`);
    }

    async startLogin(): Promise<PendingLogin> {
        if (this.#pending && this.#pending.expiresAt > Date.now()) {
            return this.#pending;
        }
        const { device_authorization_endpoint, token_endpoint } = await this.#discover();
        if (!device_authorization_endpoint) {
            throw new Error('The identity provider offers no device authorization endpoint.');
        }
        const verifier = randomBytes(32).toString('base64url');
        const device = await this.#post<{ device_code: string; user_code: string; verification_uri: string; verification_uri_complete?: string; expires_in: number; interval?: number }>(
            device_authorization_endpoint,
            {
                client_id: this.#config.clientId,
                scope: 'openid offline_access',
                code_challenge: createHash('sha256').update(verifier).digest('base64url'),
                code_challenge_method: 'S256',
            },
        );
        const expiresAt = Date.now() + device.expires_in * 1000;
        const done = this.#poll(token_endpoint, device.device_code, verifier, (device.interval ?? 5) * 1000, expiresAt).finally(() => {
            if (this.#pending?.done === done) this.#pending = undefined;
        });
        done.catch(() => undefined);
        this.#pending = { url: device.verification_uri_complete ?? device.verification_uri, code: device.user_code, expiresAt, done };
        return this.#pending;
    }

    async #poll(tokenEndpoint: string, deviceCode: string, verifier: string, interval: number, deadline: number): Promise<void> {
        while (Date.now() < deadline) {
            await sleep(interval);
            try {
                const token = await this.#post<TokenResponse>(tokenEndpoint, {
                    grant_type: 'urn:ietf:params:oauth:grant-type:device_code',
                    client_id: this.#config.clientId,
                    device_code: deviceCode,
                    code_verifier: verifier,
                });
                await this.#save(token);
                return;
            } catch (error) {
                const code = error instanceof OidcError ? error.code : undefined;
                if (code === 'authorization_pending') continue;
                if (code === 'slow_down') {
                    interval += 5000;
                    continue;
                }
                throw error;
            }
        }
        throw new Error('The login code expired.');
    }

    async logout(): Promise<void> {
        await rm(this.#file, { force: true });
    }

    async #refresh(): Promise<Credentials> {
        const { refresh_token } = await this.#load();
        const { token_endpoint } = await this.#discover();
        try {
            return await this.#save(await this.#post<TokenResponse>(token_endpoint, { grant_type: 'refresh_token', client_id: this.#config.clientId, refresh_token }));
        } catch (error) {
            if (error instanceof OidcError && error.code === 'invalid_grant') {
                throw new LoginRequiredError('The TALVIS login has expired or was revoked.');
            }
            throw error;
        }
    }

    async #load(): Promise<Credentials> {
        try {
            return JSON.parse(await readFile(this.#file, 'utf8')) as Credentials;
        } catch {
            throw new LoginRequiredError('Not logged in to TALVIS.');
        }
    }

    async #save(token: TokenResponse): Promise<Credentials> {
        const credentials: Credentials = { access_token: token.access_token, refresh_token: token.refresh_token, expires_at: Date.now() + token.expires_in * 1000 };
        await mkdir(CREDENTIALS_DIR, { recursive: true, mode: 0o700 });
        await writeFile(this.#file, JSON.stringify(credentials), { mode: 0o600 });
        return credentials;
    }

    async #discover(): Promise<Discovery> {
        if (!this.#discovery) {
            const response = await fetch(`${this.#config.issuer}/.well-known/openid-configuration`);
            if (!response.ok) {
                throw new Error(`OpenID discovery failed for ${this.#config.issuer}: HTTP ${response.status}`);
            }
            const discovery = (await response.json()) as Discovery;
            for (const endpoint of [discovery.token_endpoint, discovery.device_authorization_endpoint]) {
                if (endpoint !== undefined && !this.#isOnIssuerOrigin(endpoint)) {
                    throw new Error(`OpenID discovery for ${this.#config.issuer} names an endpoint outside the issuer: ${endpoint}`);
                }
            }
            this.#discovery = discovery;
        }
        return this.#discovery;
    }

    #isOnIssuerOrigin(url: string): boolean {
        try {
            return new URL(url).origin === new URL(this.#config.issuer).origin;
        } catch {
            return false;
        }
    }

    async #post<T>(url: string, form: Record<string, string>): Promise<T> {
        // nosemgrep: nodejs_scan.javascript-ssrf-rule-node_ssrf
        const response = await fetch(url, { method: 'POST', headers: { 'Content-Type': 'application/x-www-form-urlencoded' }, body: new URLSearchParams(form) });
        const payload = (await response.json()) as T & { error?: string; error_description?: string };
        if (!response.ok || payload.error) {
            throw new OidcError(payload.error ?? `http_${response.status}`, payload.error_description);
        }
        return payload;
    }
}

class OidcError extends Error {
    constructor(
        readonly code: string,
        description?: string,
    ) {
        super(description ? `${code}: ${description}` : code);
    }
}
