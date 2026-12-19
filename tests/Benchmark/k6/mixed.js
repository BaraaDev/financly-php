// The mixed workload: every iteration picks one part by weight and runs all of its requests (all count).
import { currentUser, options as baseOptions, runRequests, scenario, variablesFor } from './lib/checks.js';

export const options = baseOptions();

const totalWeight = scenario.mix.reduce((sum, part) => sum + part.weight, 0);

function pick() {
    let roll = Math.random() * totalWeight;

    for (const part of scenario.mix) {
        roll -= part.weight;

        if (roll < 0) {
            return part;
        }
    }

    return scenario.mix[scenario.mix.length - 1];
}

export default function () {
    const part = pick();

    runRequests(part.requests, variablesFor(currentUser()), part.auth, true);
}
