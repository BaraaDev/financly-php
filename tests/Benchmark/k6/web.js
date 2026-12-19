// Web scenarios: a session per workspace owner. The runner passes SESSIONS_FILE (from login.js) so that
// repeated runs do not hit the login rate limit; without it, setup() signs every owner in once.
import { currentUser, login, options as baseOptions, owners, runRequests, scenario, useCookies, variablesFor } from './lib/checks.js';

export const options = baseOptions();

const cachedSessions = __ENV.SESSIONS_FILE ? JSON.parse(open(__ENV.SESSIONS_FILE)) : null;
let signedIn = false;

export function setup() {
    if (cachedSessions) {
        return cachedSessions;
    }

    const sessions = {};

    for (const user of owners()) {
        sessions[user.email] = login(user);
    }

    return sessions;
}

export default function (sessions) {
    const user = currentUser();

    if (!signedIn) {
        useCookies(sessions[user.email]);
        signedIn = true;
    }

    runRequests(scenario.requests, variablesFor(user), scenario.auth, false);
}
