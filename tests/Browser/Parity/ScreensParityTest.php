<?php

use Illuminate\Support\Facades\DB;
use Tests\Contract\BenchData;

/*
| Screen parity (spec 008 T084, contracts/parity.md "Screens"): each screen in both languages, both
| appearances, desktop and phone, captured on both editions with the same bench user and compared
| pixel by pixel after masking dynamic regions. Needs both editions serving the bench copies:
| PHP_SCREENS_URL (default http://localhost:8200) and RUST_SCREENS_URL (default http://127.0.0.1:8100),
| on different hosts so their session cookies stay apart.
| Run with `php artisan test --group=parity-screens`.
*/

const PARITY_MAX_DIFFERENCE = 0.01;

/** Elements whose content changes between runs or editions: times, tokens, CSRF fields, QR codes. */
const PARITY_MASKS = ['time', '[data-parity-mask]', 'input[name=_token]', '[data-relative-time]'];

/**
 * @var array<string, string>
 */
const PARITY_SCREENS = [
    'dashboard' => '/w/{workspace}',
    'transactions' => '/w/{workspace}/transactions',
    'accounts' => '/w/{workspace}/accounts',
    'categories' => '/w/{workspace}/categories',
    'debts' => '/w/{workspace}/debts',
    'parties' => '/w/{workspace}/parties',
    'members' => '/w/{workspace}/members',
    'exchange-rates' => '/w/{workspace}/exchange-rates',
    'ledger-entries' => '/w/{workspace}/ledger',
    'trial-balance' => '/w/{workspace}/ledger/trial-balance',
    'chart-of-accounts' => '/w/{workspace}/ledger/accounts',
    'periods' => '/w/{workspace}/ledger/periods',
    'audit' => '/w/{workspace}/audit',
    'settings' => '/settings',
    'security' => '/settings/security',
    'new-workspace' => '/workspaces/create',
    'transaction' => '/w/{workspace}/transactions/{transaction}',
    'debt' => '/w/{workspace}/debts/{debt}',
    'party-statement' => '/w/{workspace}/parties/{party}/statement',
    'first-account' => '/w/{workspace}/welcome/first-account',
    'onboarding' => '/onboarding',
    'confirm-password' => '/user/confirm-password',
];

/**
 * Pages a guest sees, in each language (`?lang=`), light appearance.
 *
 * @var array<string, string>
 */
const PARITY_GUEST_SCREENS = [
    'login' => '/login',
    'register' => '/register',
    'forgot-password' => '/forgot-password',
];

/**
 * Screens that differ for a reason recorded as an open gap in specs/008-php-rust-benchmark/parity-gaps.md:
 * their differences are reported as incomplete, not as failures.
 *
 * @var array<string, string>
 */
const PARITY_KNOWN_GAPS = [];

/*
| One test signs in once per edition and walks every screen: signing in per screen would trip the
| login limiter (5 a minute), and the throttled login page would then be compared with itself.
| PARITY_SCREENS=parties,members limits the run to some screens.
*/
it('looks the same on both editions', function () {
    $login = BenchData::login('business_owner');
    $only = array_filter(explode(',', (string) getenv('PARITY_SCREENS')));
    $screens = $only === [] ? PARITY_SCREENS : array_intersect_key(PARITY_SCREENS, array_flip($only));
    $editions = [
        'php' => [rtrim(getenv('PHP_SCREENS_URL') ?: 'http://localhost:8200', '/'), 'bench_php'],
        'rust' => [rtrim(getenv('RUST_SCREENS_URL') ?: 'http://127.0.0.1:8100', '/'), 'bench_rust'],
    ];
    $pages = [];
    $failures = [];
    $known = [];

    foreach ($editions as $edition => [$baseUrl]) {
        $pages[$edition] = visit("{$baseUrl}/login")
            ->fill('email', $login['email'])
            ->fill('password', $login['password'])
            ->press('[type=submit]')
            ->wait(1)
            ->assertPathIsNot('/login');
    }

    foreach ($screens as $screen => $path) {
        $bench = BenchData::workspace($login['workspace']);
        $path = str_replace(['{workspace}', '{transaction}', '{debt}', '{party}'], [$login['workspace'], $bench['transaction'] ?? '', $bench['debt'] ?? '', $bench['party'] ?? ''], $path);

        foreach (['ar', 'en'] as $locale) {
            foreach (['light', 'dark'] as $appearance) {
                foreach (['desktop' => [1280, 900], 'phone' => [390, 844]] as $device => [$width, $height]) {
                    $shots = [];

                    foreach ($editions as $edition => [$baseUrl, $connection]) {
                        DB::connection($connection)->table('users')->where('email', $login['email'])->update(['locale' => $locale, 'appearance' => $appearance]);

                        $name = "parity-{$screen}.{$locale}.{$appearance}.{$device}.{$edition}.png";
                        $page = $pages[$edition]->resize($width, $height)
                            ->navigate("{$baseUrl}{$path}")
                            ->assertPathIs($path)
                            ->assertNoJavaScriptErrors();

                        $page->script(sprintf(
                            'document.querySelectorAll(%s).forEach((element) => { element.style.visibility = "hidden"; });',
                            json_encode(implode(',', PARITY_MASKS)),
                        ));
                        $page->screenshot(fullPage: true, filename: $name);
                        $shots[$edition] = base_path("tests/Browser/Screenshots/{$name}");
                    }

                    $difference = parityPixelDifference($shots['php'], $shots['rust']);

                    if ($difference > PARITY_MAX_DIFFERENCE && isset(PARITY_KNOWN_GAPS[$screen])) {
                        $known[PARITY_KNOWN_GAPS[$screen]][] = sprintf('%s %s/%s/%s %.2f%%', $screen, $locale, $appearance, $device, $difference * 100);
                    } elseif ($difference > PARITY_MAX_DIFFERENCE) {
                        $failures[] = sprintf('%s %s/%s/%s differs by %.2f%% (%s vs %s)', $screen, $locale, $appearance, $device, $difference * 100, $shots['php'], $shots['rust']);
                    }
                }
            }
        }
    }

    expect($failures)->toBe([]);

    if ($known !== []) {
        $this->markTestIncomplete('Known gaps: '.collect($known)->map(fn (array $shots, string $gap): string => "{$gap} (".implode(', ', $shots).')')->implode('; '));
    }
})->group('parity-screens');

it('shows guests the same pages on both editions', function () {
    $editions = [
        'php' => rtrim(getenv('PHP_SCREENS_URL') ?: 'http://localhost:8200', '/'),
        'rust' => rtrim(getenv('RUST_SCREENS_URL') ?: 'http://127.0.0.1:8100', '/'),
    ];
    $failures = [];

    foreach (PARITY_GUEST_SCREENS as $screen => $path) {
        foreach (['ar', 'en'] as $locale) {
            foreach (['desktop' => [1280, 900], 'phone' => [390, 844]] as $device => [$width, $height]) {
                $shots = [];

                foreach ($editions as $edition => $baseUrl) {
                    $name = "parity-guest-{$screen}.{$locale}.{$device}.{$edition}.png";
                    $page = visit("{$baseUrl}{$path}?lang={$locale}")->resize($width, $height)
                        ->assertPathIs($path)
                        ->assertNoJavaScriptErrors();

                    $page->script(sprintf(
                        'document.querySelectorAll(%s).forEach((element) => { element.style.visibility = "hidden"; });',
                        json_encode(implode(',', PARITY_MASKS)),
                    ));
                    $page->screenshot(fullPage: true, filename: $name);
                    $shots[$edition] = base_path("tests/Browser/Screenshots/{$name}");
                }

                $difference = parityPixelDifference($shots['php'], $shots['rust']);

                if ($difference > PARITY_MAX_DIFFERENCE) {
                    $failures[] = sprintf('%s %s/%s differs by %.2f%% (%s vs %s)', $screen, $locale, $device, $difference * 100, $shots['php'], $shots['rust']);
                }
            }
        }
    }

    expect($failures)->toBe([]);
})->group('parity-screens');

/**
 * The share of pixels that differ, comparing the images over the larger canvas.
 */
function parityPixelDifference(string $first, string $second): float
{
    $left = new Imagick($first);
    $right = new Imagick($second);
    $width = max($left->getImageWidth(), $right->getImageWidth());
    $height = max($left->getImageHeight(), $right->getImageHeight());

    foreach ([$left, $right] as $image) {
        $image->extentImage($width, $height, 0, 0);
    }

    // ImageMagick versions disagree on whether the AE metric is a pixel count or a share, so count
    // the pixels that differ by more than 2% (the fuzz) directly.
    $left->compositeImage($right, Imagick::COMPOSITE_DIFFERENCE, 0, 0);
    $left->transformImageColorspace(Imagick::COLORSPACE_GRAY);
    $left->thresholdImage(0.02 * Imagick::getQuantum());

    return $left->getImageChannelMean(Imagick::CHANNEL_GRAY)['mean'] / Imagick::getQuantum();
}
