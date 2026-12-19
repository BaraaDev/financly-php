// Signs every workspace owner in once and writes their session cookies to SESSIONS_OUT, for web.js.
// Run by the benchmark before web scenarios and again after a database reset (sessions live in the database).
import { login, options as baseOptions, owners } from './lib/checks.js';

const { insecureSkipTLSVerify, setupTimeout } = baseOptions();

export const options = { vus: 1, iterations: 1, insecureSkipTLSVerify, setupTimeout };

export function setup() {
    const sessions = {};

    for (const user of owners()) {
        sessions[user.email] = login(user);
    }

    return sessions;
}

export default function () {}

export function handleSummary(data) {
    return { [__ENV.SESSIONS_OUT]: JSON.stringify(data.setup_data || {}) };
}
