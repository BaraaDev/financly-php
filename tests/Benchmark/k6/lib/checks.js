// Shared k6 code for the spec 008 benchmark (tests/Benchmark/k6/{api,web,mixed}.js).
//
// Environment (set by `php artisan financly:benchmark`):
//   TARGET_URL      base URL of the edition under test, e.g. http://127.0.0.1:8100
//   SCENARIO        scenario key from tests/Benchmark/scenarios.php
//   SCENARIOS_FILE  the scenarios exported as JSON by the runner
//   TOKENS_FILE     storage/benchmarks/tokens.json written by BenchmarkSeeder
//   SESSIONS_FILE   optional: session cookies per user from login.js (web scenarios)
//   VUS, DURATION   concurrency and window, e.g. 10 and 4s
//
// Every measured request adds to bench_requests and bench_latency. A request whose status, JSON path
// or HTML marker is wrong adds to bench_errors (FR-022: wrong responses count as errors).

import http from 'k6/http';
import encoding from 'k6/encoding';
import { Counter, Trend } from 'k6/metrics';

export const latency = new Trend('bench_latency', true);
export const requests = new Counter('bench_requests');
export const errors = new Counter('bench_errors');

const RECEIPT_PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==';

export const target = (__ENV.TARGET_URL || '').replace(/\/+$/, '');
export const tokens = JSON.parse(open(__ENV.TOKENS_FILE));
export const scenarios = JSON.parse(open(__ENV.SCENARIOS_FILE));
export const scenario = __ENV.SCENARIO ? scenarios[__ENV.SCENARIO] : null;

if (__ENV.SCENARIO && !scenario) {
    throw new Error(`Unknown scenario ${__ENV.SCENARIO}`);
}

const receipt = encoding.b64decode(RECEIPT_PNG, 'std');

export function options() {
    return {
        vus: Number(__ENV.VUS || 1),
        duration: __ENV.DURATION || '4s',
        insecureSkipTLSVerify: true,
        summaryTrendStats: ['avg', 'min', 'med', 'max', 'p(50)', 'p(95)', 'p(99)', 'count'],
        setupTimeout: '120s',
        // Keep each VU's session cookies across iterations (k6 clears them by default).
        noCookiesReset: true,
    };
}

export function owners() {
    return tokens.users.filter((user) => user.owner);
}

// The bench user of the current VU: workspace owners in turn, so VUs spread over the workspaces.
export function currentUser() {
    const list = owners();

    return list[(Math.max(__VU, 1) - 1) % list.length];
}

export function variablesFor(user) {
    const fixtures = tokens.workspaces.find((workspace) => workspace.workspace === user.workspace) || {};

    return Object.assign({}, fixtures, {
        email: user.email,
        password: user.password,
        token: user.token,
        today: tokens.anchor,
        rate_day: `${tokens.anchor.slice(0, 8)}01`,
    });
}

function uuid() {
    return 'xxxxxxxx-xxxx-4xxx-yxxx-xxxxxxxxxxxx'.replace(/[xy]/g, (char) => {
        const random = (Math.random() * 16) | 0;

        return (char === 'x' ? random : (random & 0x3) | 0x8).toString(16);
    });
}

function value(name, variables) {
    if (name === 'uuid') {
        return uuid();
    }

    if (name === 'unique') {
        return `${__VU}${__ITER}${Math.random().toString(36).slice(2, 8)}`;
    }

    return variables[name];
}

// Same rules as App\Support\Benchmark\Scenarios::render(): a string that is exactly one placeholder keeps its type.
export function render(template, variables) {
    if (Array.isArray(template)) {
        return template.map((item) => render(item, variables));
    }

    if (template !== null && typeof template === 'object') {
        const rendered = {};

        for (const key of Object.keys(template)) {
            rendered[key] = render(template[key], variables);
        }

        return rendered;
    }

    if (typeof template !== 'string') {
        return template;
    }

    const whole = template.match(/^\{(\w+)\}$/);

    if (whole) {
        const found = value(whole[1], variables);

        return found === undefined ? template : found;
    }

    return template.replace(/\{(\w+)\}/g, (match, name) => {
        const found = value(name, variables);

        return found === undefined ? match : String(found);
    });
}

export function jsonPath(body, path) {
    return path.split('.').reduce((current, key) => (current === null || current === undefined ? undefined : current[key]), body);
}

function queryString(query) {
    const pairs = Object.keys(query || {}).map((key) => `${encodeURIComponent(key)}=${encodeURIComponent(query[key])}`);

    return pairs.length ? `?${pairs.join('&')}` : '';
}

// True when the response is the one the scenario expects.
export function isExpected(response, check, auth) {
    if (response.status !== check.status) {
        return false;
    }

    if (auth === 'session' && /\/login(\?|$)/.test(response.url || '')) {
        return false;
    }

    if (check.json) {
        try {
            if (jsonPath(response.json(), check.json) === undefined) {
                return false;
            }
        } catch (error) {
            return false;
        }
    }

    if (check.html && !(response.body || '').includes(check.html)) {
        return false;
    }

    return true;
}

function send(request, variables, auth) {
    const url = `${target}${render(request.path, variables)}${queryString(render(request.query, variables))}`;
    const headers = { 'Accept-Language': 'en' };
    let body = null;

    if (auth === 'session') {
        headers.Accept = 'text/html';
    } else {
        headers.Accept = 'application/json';
    }

    const bearer = request.bearer ? render(request.bearer, variables) : auth === 'token' ? variables.token : null;

    if (bearer) {
        headers.Authorization = `Bearer ${bearer}`;
    }

    if (request.multipart) {
        body = {};

        for (const field of Object.keys(request.multipart)) {
            body[field] = http.file(receipt, request.multipart[field], 'image/png');
        }
    } else if (request.body) {
        headers['Content-Type'] = 'application/json';
        body = JSON.stringify(render(request.body, variables));
    }

    return http.request(request.method, url, body, { headers, redirects: auth === 'session' ? 5 : 0, tags: { name: request.path } });
}

// Run a scenario's requests once. Measured requests count; a failed setup request counts as one failed request.
export function runRequests(requestList, variables, auth, measureAll) {
    const saved = Object.assign({}, variables);

    for (const request of requestList) {
        const measured = measureAll || request.measure !== false;
        const response = send(request, saved, auth);
        const expected = isExpected(response, request.check, auth);

        if (measured) {
            requests.add(1);
            latency.add(response.timings.duration);
        }

        if (!expected) {
            if (!measured) {
                requests.add(1);
            }

            errors.add(1);

            return false;
        }

        for (const name of Object.keys(request.save || {})) {
            saved[name] = jsonPath(response.json(), request.save[name]);
        }
    }

    return true;
}

// Sign in through the login form with its CSRF token and return the session cookies.
export function login(user) {
    const jar = http.cookieJar();
    jar.clear(target);

    const page = http.get(`${target}/login`, { headers: { Accept: 'text/html' } });
    const html = page.body || '';
    const match = html.match(/name="_token"\s+value="([^"]+)"/) || html.match(/<meta\s+name="csrf-token"\s+content="([^"]+)"/);

    if (!match) {
        throw new Error(`No CSRF token on ${target}/login (status ${page.status})`);
    }

    const response = http.post(`${target}/login`, { _token: match[1], email: user.email, password: user.password }, {
        headers: { Accept: 'text/html', 'X-CSRF-TOKEN': match[1] },
        redirects: 5,
    });

    if (response.status !== 200 || /\/login(\?|$)/.test(response.url || '')) {
        throw new Error(`Login failed for ${user.email} on ${target}: status ${response.status}, url ${response.url}`);
    }

    return jar.cookiesForURL(target);
}

export function useCookies(cookies) {
    const jar = http.cookieJar();

    for (const name of Object.keys(cookies || {})) {
        const values = cookies[name];

        jar.set(target, name, Array.isArray(values) ? values[values.length - 1] : values);
    }
}
