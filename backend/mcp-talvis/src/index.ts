#!/usr/bin/env node
import { StdioServerTransport } from '@modelcontextprotocol/sdk/server/stdio.js';
import { OidcSession } from './auth.js';
import { createServer } from './server.js';
import { TalvisClient } from './talvis-client.js';

const required = (name: string, example: string): string => {
    const value = process.env[name];
    if (!value) {
        console.error(`${name} is not set (e.g. ${example}).`);
        process.exit(1);
    }
    return value;
};

const baseUrl = required('TALVIS_URL', 'https://talvis.example.com/backend/api');
const session = new OidcSession({
    issuer: required('TALVIS_OIDC_ISSUER', 'https://auth.example.com/realms/example'),
    clientId: process.env.TALVIS_OIDC_CLIENT_ID ?? 'talvis',
});

switch (process.argv[2]) {
    case 'login':
        await session.login((line) => console.log(line));
        break;
    case 'logout':
        await session.logout();
        console.log('Logged out.');
        break;
    default:
        await createServer(new TalvisClient(baseUrl, session)).connect(new StdioServerTransport());
}
