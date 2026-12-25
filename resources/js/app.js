/**
 * Count-up for display figures, started from Blade with x-init="window.countUp?.($el)".
 * The digits roll to their value on first paint, and again whenever Livewire swaps the text (another month),
 * keeping the sign, separators and decimals exactly as the server rendered them.
 */
const reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)');
const FIGURE = /^(\D*)(\d[\d,]*)(?:\.(\d+))?(\D*)$/;
const DURATION = 800;

const parseFigure = (text) => {
    const match = text.trim().match(FIGURE);

    if (! match) {
        return null;
    }

    const [, prefix, whole, decimals = '', suffix] = match;
    const digits = whole.replaceAll(',', '');

    return { prefix, suffix, decimals: decimals.length, digits: digits.length, value: Number(decimals ? `${digits}.${decimals}` : digits) };
};

const formatFigure = (figure, value) =>
    figure.prefix + value.toLocaleString('en-US', { minimumFractionDigits: figure.decimals, maximumFractionDigits: figure.decimals }) + figure.suffix;

window.countUp = (element) => {
    if (reducedMotion.matches) {
        return;
    }

    let frame = null;
    let shown = null;

    const observer = new MutationObserver(() => roll());

    // Our own writes must not look like a new value from the server.
    const write = (text) => {
        element.textContent = text;
        observer.takeRecords();
    };

    const roll = () => {
        const final = element.textContent;
        const figure = parseFigure(final);

        cancelAnimationFrame(frame);

        if (! figure) {
            shown = null;

            return;
        }

        // First paint starts from the smallest number with as many digits, so the figure keeps its width while it rolls.
        const from = shown ?? (figure.digits > 1 ? 10 ** (figure.digits - 1) : 0);
        const startedAt = performance.now();

        const step = (now) => {
            const progress = Math.min(1, (now - startedAt) / DURATION);

            if (progress === 1) {
                shown = figure.value;
                write(final);

                return;
            }

            shown = from + (figure.value - from) * (1 - (1 - progress) ** 3);
            write(formatFigure(figure, shown));
            frame = requestAnimationFrame(step);
        };

        frame = requestAnimationFrame(step);
    };

    roll();
    observer.observe(element, { childList: true, characterData: true, subtree: true });
};

/**
 * Search folding: case, diacritics, tatweel and the alef / ya / ta-marbuta variants are ignored,
 * so «احمد» finds «أحمد» and «مدرسه» finds «مدرسة».
 */
const fold = (text) =>
    text
        .toLowerCase()
        .normalize('NFKD')
        .replace(/[̀-ًͯ-ٰٟـ]/g, '')
        .replace(/ى/g, 'ي')
        .replace(/ة/g, 'ه')
        .trim();

/**
 * The parts of a field (native control, trigger, panel…) are found from the field's root, not through $refs:
 * when a Livewire morph turns a plain element into one of these fields, Alpine starts it before it knows the refs.
 */
const part = (field, name) => field.$root?.querySelector(`[data-part="${name}"]`) ?? null;

/**
 * Puts a field's panel under its trigger, or above it when there is more room there. Fixed to the viewport,
 * so dialogs, tables and cards that clip their content cannot cut the panel off.
 */
const placePanel = (field, { width, wanted, tallest = Infinity }) => {
    const panel = part(field, 'panel');
    const trigger = part(field, 'trigger');

    if (! panel || ! trigger) {
        return;
    }

    const anchor = trigger.getBoundingClientRect();
    const size = Math.min(width(anchor), window.innerWidth - 16);
    const rtl = getComputedStyle(trigger).direction === 'rtl';
    const left = Math.min(Math.max(8, rtl ? anchor.right - size : anchor.left), window.innerWidth - size - 8);
    const below = window.innerHeight - anchor.bottom - 16;
    const above = anchor.top - 16;
    const upwards = below < wanted(panel) && above > below;

    Object.assign(panel.style, {
        width: `${size}px`,
        left: `${left}px`,
        top: upwards ? 'auto' : `${anchor.bottom + 8}px`,
        bottom: upwards ? `${window.innerHeight - anchor.top + 8}px` : 'auto',
        maxHeight: `${Math.min(tallest, Math.max(140, upwards ? above : below))}px`,
    });
};

// Writes a choice to the native control the way a person would: input and change for wire:model, blur for wire:model.blur.
const writeNative = (native, value) => {
    if (native.value === value) {
        return;
    }

    native.value = value;
    native.dispatchEvent(new Event('input', { bubbles: true }));
    native.dispatchEvent(new Event('change', { bubbles: true }));
    native.dispatchEvent(new Event('blur'));
};

// The week starts on Saturday, as in Egypt.
const WEEK_STARTS_ON = 6;

const pad = (number) => String(number).padStart(2, '0');
const toIso = (date) => `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}`;

const fromIso = (iso) => {
    const match = /^(\d{4})-(\d{2})-(\d{2})$/.exec(iso ?? '');

    return match ? new Date(Number(match[1]), Number(match[2]) - 1, Number(match[3])) : null;
};

// Dates read like the ones the server prints («8 ديسمبر 2026», "8 December 2026"), with Latin digits in both languages.
const formatters = {};

const dateText = (date, options) => {
    const language = document.documentElement.lang === 'en' ? 'en-GB' : 'ar';
    const key = language + JSON.stringify(options);

    formatters[key] ??= new Intl.DateTimeFormat(`${language}-u-ca-gregory-nu-latn`, options);

    return formatters[key].format(date);
};

document.addEventListener('alpine:init', () => {
    /**
     * The menu behind <x-select>. The native <select> stays in the page as the source of truth (so wire:model,
     * plain forms and validation keep working); this draws the trigger and the option list, with a search box
     * once the list is long, and writes the choice back to the native element with real events.
     */
    window.Alpine.data('selectMenu', () => ({
        open: false,
        options: [],
        value: '',
        label: '',
        disabled: false,
        query: '',
        active: 0,

        init() {
            const native = part(this, 'native');

            this.sync();
            this.observer = new MutationObserver(() => this.sync());

            if (native) {
                this.observer.observe(native, { childList: true, subtree: true, characterData: true, attributes: true });
            }

            // wire:model applies its value after this component starts.
            requestAnimationFrame(() => this.sync());
        },

        destroy() {
            this.observer.disconnect();
        },

        sync() {
            const native = part(this, 'native');

            if (! native) {
                return;
            }

            this.options = [...native.options].map((option) => ({ value: option.value, label: option.textContent.trim(), disabled: option.disabled }));
            this.value = native.value;
            this.label = native.selectedOptions[0]?.textContent.trim() ?? '';
            this.disabled = native.disabled;
        },

        get searchable() {
            return this.options.length > 7;
        },

        get filtered() {
            const needle = fold(this.query);

            return needle === '' ? this.options : this.options.filter((option) => fold(option.label).includes(needle));
        },

        toggle() {
            this.open ? this.close() : this.show();
        },

        show() {
            if (this.disabled) {
                return;
            }

            this.sync();
            this.query = '';
            this.active = Math.max(0, this.options.findIndex((option) => option.value === this.value));
            this.open = true;

            this.$nextTick(() => {
                this.place();
                part(this, this.searchable ? 'search' : 'list')?.focus({ preventScroll: true });
                this.reveal();
            });
        },

        close(refocus = true) {
            if (! this.open) {
                return;
            }

            this.open = false;

            if (refocus) {
                part(this, 'trigger')?.focus({ preventScroll: true });
            }
        },

        choose(option) {
            const native = part(this, 'native');

            if (! native || ! option || option.disabled) {
                return;
            }

            writeNative(native, option.value);
            this.sync();
            this.close();
        },

        move(step) {
            const count = this.filtered.length;

            if (count > 0) {
                this.active = (this.active + step + count) % count;
                this.reveal();
            }
        },

        reveal() {
            this.$nextTick(() => part(this, 'list')?.querySelector('[data-active]')?.scrollIntoView({ block: 'nearest' }));
        },

        place() {
            placePanel(this, { width: (anchor) => Math.max(anchor.width, 224), wanted: () => 220, tallest: 360 });
        },
    }));

    /**
     * The calendar behind <x-date-picker>. As with the select, the native <input type="date"> stays in the page
     * as the source of truth and keeps its ISO value; this draws the trigger and the month, and writes the day back.
     */
    window.Alpine.data('datePicker', () => ({
        open: false,
        value: '',
        min: '',
        max: '',
        disabled: false,
        clearable: true,
        today: '',
        view: 'days',
        year: 0,
        month: 0,
        cursor: '',

        init() {
            // "Today" comes from the server, which knows the workspace's timezone.
            this.today = fromIso(this.$root.dataset.today) ? this.$root.dataset.today : toIso(new Date());
            this.look(this.today);
            this.sync();
            // wire:model applies its value after this component starts.
            requestAnimationFrame(() => this.sync());
        },

        sync() {
            const native = part(this, 'native');

            if (! native) {
                return;
            }

            this.value = fromIso(native.value) ? native.value : '';
            this.min = native.min;
            this.max = native.max;
            this.disabled = native.disabled || native.readOnly;
            this.clearable = ! native.required;
        },

        get label() {
            const date = fromIso(this.value);

            return date ? dateText(date, { day: 'numeric', month: 'long', year: 'numeric' }) : '';
        },

        get title() {
            return dateText(new Date(this.year, this.month, 1), { month: 'long', year: 'numeric' });
        },

        get weekdays() {
            // 1 January 2023 was a Sunday, so day "1 + n" of that month falls on weekday n.
            return Array.from({ length: 7 }, (_, index) => {
                const date = new Date(2023, 0, 1 + ((WEEK_STARTS_ON + index) % 7));

                return { short: dateText(date, { weekday: 'narrow' }), long: dateText(date, { weekday: 'long' }) };
            });
        },

        // Always six weeks, so the panel keeps its height from month to month.
        get days() {
            const lead = (new Date(this.year, this.month, 1).getDay() - WEEK_STARTS_ON + 7) % 7;

            return Array.from({ length: 42 }, (_, index) => {
                const date = new Date(this.year, this.month, 1 - lead + index);
                const iso = toIso(date);

                return {
                    iso,
                    day: date.getDate(),
                    label: dateText(date, { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' }),
                    blocked: this.blocked(iso),
                    state: iso === this.value ? 'selected' : iso === this.today ? 'today' : date.getMonth() === this.month ? 'idle' : 'outside',
                };
            });
        },

        get months() {
            const isMonthOf = (iso, index) => {
                const date = fromIso(iso);

                return date !== null && date.getFullYear() === this.year && date.getMonth() === index;
            };

            return Array.from({ length: 12 }, (_, index) => ({
                index,
                label: dateText(new Date(this.year, index, 1), { month: 'long' }),
                state: isMonthOf(this.value, index) ? 'selected' : isMonthOf(this.today, index) ? 'today' : 'idle',
            }));
        },

        blocked(iso) {
            return (this.min !== '' && iso < this.min) || (this.max !== '' && iso > this.max);
        },

        toggle() {
            this.open ? this.close() : this.show();
        },

        show() {
            if (this.disabled) {
                return;
            }

            this.sync();
            this.view = 'days';
            this.look(this.value || this.today);
            this.open = true;

            this.$nextTick(() => {
                this.place();
                part(this, 'days')?.focus({ preventScroll: true });
            });
        },

        close(refocus = true) {
            if (! this.open) {
                return;
            }

            this.open = false;

            if (refocus) {
                part(this, 'trigger')?.focus({ preventScroll: true });
            }
        },

        // Shows the month of a day and puts the keyboard cursor on that day.
        look(iso) {
            const date = fromIso(iso) ?? new Date();

            this.year = date.getFullYear();
            this.month = date.getMonth();
            this.cursor = toIso(date);
        },

        // Turns the pages by whole months, keeping the cursor on the same day number where the month has it.
        turn(months) {
            const day = fromIso(this.cursor)?.getDate() ?? 1;
            const target = new Date(this.year, this.month + months, 1);
            const lastDay = new Date(target.getFullYear(), target.getMonth() + 1, 0).getDate();

            this.look(toIso(new Date(target.getFullYear(), target.getMonth(), Math.min(day, lastDay))));
        },

        // The arrows in the header: a month at a time over the days, a year at a time over the months.
        step(direction) {
            this.turn(this.view === 'months' ? direction * 12 : direction);
        },

        pickMonth(index) {
            this.turn(index - this.month);
            this.view = 'days';
            this.$nextTick(() => part(this, 'days')?.focus({ preventScroll: true }));
        },

        choose(iso) {
            if (! this.blocked(iso)) {
                this.write(iso);
            }
        },

        write(value) {
            const native = part(this, 'native');

            if (native) {
                writeNative(native, value);
                this.sync();
                this.close();
            }
        },

        // Keys over the days: arrows by day and week, Home/End within the week, PageUp/PageDown by month (with Shift, by year).
        key(event) {
            const forward = getComputedStyle(event.currentTarget).direction === 'rtl' ? 'ArrowLeft' : 'ArrowRight';
            const backward = forward === 'ArrowLeft' ? 'ArrowRight' : 'ArrowLeft';
            const cursor = fromIso(this.cursor) ?? new Date();
            const weekday = (cursor.getDay() - WEEK_STARTS_ON + 7) % 7;
            const days = { ArrowUp: -7, ArrowDown: 7, [forward]: 1, [backward]: -1, Home: -weekday, End: 6 - weekday };

            if (event.key in days) {
                cursor.setDate(cursor.getDate() + days[event.key]);
                this.look(toIso(cursor));
            } else if (event.key === 'PageUp' || event.key === 'PageDown') {
                this.turn((event.key === 'PageUp' ? -1 : 1) * (event.shiftKey ? 12 : 1));
            } else if (event.key === 'Enter' || event.key === ' ') {
                this.choose(this.cursor);
            } else {
                return;
            }

            event.preventDefault();
        },

        // Tabbing past either end of the panel closes it and goes back to the field.
        leave(event) {
            const stops = [...part(this, 'panel').querySelectorAll('button, [tabindex="0"]')].filter((stop) => stop.offsetParent !== null);

            if (document.activeElement === (event.shiftKey ? stops[0] : stops.at(-1))) {
                event.preventDefault();
                this.close();
            }
        },

        place() {
            placePanel(this, { width: () => 312, wanted: (panel) => panel.scrollHeight });
        },
    }));
});

/**
 * The phone's bottom tabs (<x-tab-bar>). Each page renders its own bar with the lime pill on the current tab;
 * this makes the pill travel between two tabs like a drop of liquid: the edge facing the new tab goes first
 * and the other one catches up. The motion starts on the tap, without waiting for the page, and the bar of
 * the page that arrives picks it up where it was.
 */
const TAB_TRAVEL = 460;
const TAB_EASING = 'cubic-bezier(0.22, 1, 0.36, 1)';

// Where the pill and the icons are, measured inside the bar.
const measureTabs = (bar) => {
    const tabs = [...bar.querySelectorAll('[data-tab]')];
    const active = tabs.find((tab) => tab.hasAttribute('data-active'));

    return {
        pill: active ? { left: active.offsetLeft, right: bar.clientWidth - active.offsetLeft - active.offsetWidth } : null,
        icons: tabs.map((tab) => tab.querySelector('[data-icon]').getBoundingClientRect().left - bar.getBoundingClientRect().left),
    };
};

// Plays the way from an earlier measure to the bar as it is now, starting part-way when some of it has already been shown.
const playTabs = (bar, from) => {
    const now = measureTabs(bar);
    const elapsed = performance.now() - from.startedAt;
    const traveller = bar.querySelector('[data-part="traveller"]');

    const moved = from.pill && now.pill && (Math.abs(from.pill.left - now.pill.left) > 0.5 || Math.abs(from.pill.right - now.pill.right) > 0.5);

    if (reducedMotion.matches || elapsed >= TAB_TRAVEL || ! moved || ! traveller) {
        return;
    }

    const run = (element, keyframes, options) => {
        const animation = element.animate(keyframes, { duration: TAB_TRAVEL, easing: TAB_EASING, fill: 'both', ...options });

        animation.currentTime = elapsed;

        return animation;
    };

    // The icons glide from where they stood to where the new layout puts them.
    bar.querySelectorAll('[data-icon]').forEach((icon, index) => {
        const shift = from.icons[index] - now.icons[index];

        if (Math.abs(shift) > 0.5) {
            run(icon, [{ transform: `translateX(${shift}px)` }, { transform: 'none' }], { fill: 'none' });
        }
    });

    // The edge on the side of the new tab leads, the other edge lags: that is the stretch.
    const towardsLeft = now.pill.left < from.pill.left;
    const lead = { duration: TAB_TRAVEL * 0.62 };
    const lag = { delay: TAB_TRAVEL * 0.2, duration: TAB_TRAVEL * 0.8 };

    bar.toggleAttribute('data-moving', true);
    run(traveller, [{ left: `${from.pill.left}px` }, { left: `${now.pill.left}px` }], towardsLeft ? lead : lag);
    run(traveller, [{ right: `${from.pill.right}px` }, { right: `${now.pill.right}px` }], towardsLeft ? lag : lead);
    run(traveller, [{ transform: 'scaleY(1)' }, { transform: 'scaleY(0.8)', offset: 0.4 }, { transform: 'scaleY(1.05)', offset: 0.8 }, { transform: 'scaleY(1)' }], { easing: 'linear' })
        .finished.then(() => {
            traveller.getAnimations().forEach((animation) => animation.cancel());
            bar.toggleAttribute('data-moving', false);
        })
        .catch(() => {});
};

// A page change that did not start from a tab (a link in the menu or on the page) still moves the pill, once the page is in.
document.addEventListener('livewire:navigate', () => {
    const bar = document.querySelector('[data-tab-bar]');
    const underway = window.financlyTabs && performance.now() - window.financlyTabs.startedAt < TAB_TRAVEL;

    if (bar && ! underway) {
        window.financlyTabs = { ...measureTabs(bar), startedAt: null };
    }
});

document.addEventListener('alpine:init', () => {
    window.Alpine.data('tabBar', () => ({
        init() {
            const from = window.financlyTabs;

            window.financlyTabs = null;

            if (from) {
                playTabs(this.$root, { ...from, startedAt: from.startedAt ?? performance.now() });
            }
        },

        // A tap on another tab: mark it as the current one at once and set the pill off towards it.
        go(event) {
            const tab = event.currentTarget;

            if (tab.hasAttribute('data-active') || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) {
                return;
            }

            const from = { ...measureTabs(this.$root), startedAt: performance.now() };

            this.$root.querySelectorAll('[data-tab]').forEach((other) => {
                other.toggleAttribute('data-active', other === tab);
                other.removeAttribute('aria-current');
            });
            tab.setAttribute('aria-current', 'page');

            window.financlyTabs = from;
            playTabs(this.$root, from);
        },
    }));
});

// A Livewire response can change a field's value or options without any event; let the fields read them again.
document.addEventListener('livewire:init', () => {
    window.Livewire.hook('morphed', ({ el }) => {
        requestAnimationFrame(() => el.querySelectorAll('select, input[type="date"]').forEach((field) => field.dispatchEvent(new CustomEvent('field-sync'))));
    });
});

/**
 * Faster page visits. Links marked wire:navigate.hover fetch their page while the pointer rests on them; a finger
 * starts that fetch on touch, before the tap ends. A page fetched early is shown only if nothing was saved since:
 * after a change (a Livewire request) the visit loads the page afresh instead of showing the older copy.
 */
document.addEventListener('livewire:init', () => {
    const fetchedAt = {};
    let changedAt = 0;
    const keyOf = (url) => url.pathname + url.search + url.hash;

    window.Livewire.hook('navigate.request', ({ uri }) => {
        fetchedAt[uri] = performance.now();
    });

    window.Livewire.interceptRequest(({ onSuccess }) => {
        onSuccess(() => {
            changedAt = performance.now();
        });
    });

    document.addEventListener('livewire:navigate', (event) => {
        const { url, history } = event.detail;
        const key = keyOf(url);

        // Livewire keeps an early copy for 30 seconds after it arrives, and uses it once.
        const early = fetchedAt[key] !== undefined && performance.now() - fetchedAt[key] < 40000;

        if (! history && early && fetchedAt[key] < changedAt) {
            event.preventDefault();
            delete fetchedAt[key];
            window.location.assign(url.href);
        }
    });

    document.addEventListener('livewire:navigated', () => {
        delete fetchedAt[keyOf(new URL(window.location.href))];
    });

    document.addEventListener('touchstart', (event) => {
        const link = event.target.closest?.('a[wire\\:navigate\\.hover]');

        if (link) {
            link.dispatchEvent(new MouseEvent('mouseenter'));
        }
    }, { passive: true, capture: true });
});

/**
 * Passkeys (fingerprint, face or device PIN) through the browser's WebAuthn API and Fortify's passkey routes.
 * Both resolve to null when the person cancels the prompt, and throw a message the page can show otherwise.
 */
const passkeyRequest = async (method, url, body) => {
    const response = await fetch(url, {
        method,
        headers: {
            'Accept': 'application/json',
            'Content-Type': 'application/json',
            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content ?? '',
        },
        body: body ? JSON.stringify(body) : undefined,
        credentials: 'same-origin',
    });
    const data = await response.json().catch(() => ({}));

    if (! response.ok) {
        throw new Error(Object.values(data.errors ?? {})[0]?.[0] ?? data.message ?? response.statusText);
    }

    return data;
};

const cancelled = (error) => error?.name === 'NotAllowedError' || error?.name === 'AbortError';

window.passkeysSupported = () => typeof window.PublicKeyCredential?.parseCreationOptionsFromJSON === 'function';

window.registerPasskey = async (name) => {
    const { options } = await passkeyRequest('GET', '/user/passkeys/options');

    try {
        const credential = await navigator.credentials.create({ publicKey: PublicKeyCredential.parseCreationOptionsFromJSON(options) });

        return await passkeyRequest('POST', '/user/passkeys', { name, credential: credential.toJSON() });
    } catch (error) {
        if (cancelled(error)) {
            return null;
        }

        throw error;
    }
};

window.signInWithPasskey = async (remember = false) => {
    const { options } = await passkeyRequest('GET', '/passkeys/login/options');

    try {
        const credential = await navigator.credentials.get({ publicKey: PublicKeyCredential.parseRequestOptionsFromJSON(options) });
        const { redirect } = await passkeyRequest('POST', '/passkeys/login', { credential: credential.toJSON(), remember });

        window.location.assign(redirect);

        return redirect;
    } catch (error) {
        if (cancelled(error)) {
            return null;
        }

        throw error;
    }
};
