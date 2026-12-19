// API scenarios: bearer tokens from tokens.json (or no auth). See lib/checks.js for the environment.
import { currentUser, options as baseOptions, runRequests, scenario, variablesFor } from './lib/checks.js';

export const options = baseOptions();

export default function () {
    runRequests(scenario.requests, variablesFor(currentUser()), scenario.auth, false);
}
