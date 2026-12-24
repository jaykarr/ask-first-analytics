(() => {
    'use strict';

    const settings = window.afaAdmin || {};
    const messages = settings.messages || {};
    const wait = (milliseconds) => new Promise((resolve) => { window.setTimeout(resolve, milliseconds); });

    const reviewErrors = document.querySelector('#afa-review-errors');

    if (reviewErrors) {
        reviewErrors.focus();
    }

    const post = async (action, fields = {}) => {
        const response = await window.fetch(settings.ajaxUrl, {
            method: 'POST',
            credentials: 'same-origin',
            body: new URLSearchParams({ action, _ajax_nonce: settings.nonce, ...fields }),
        });
        const result = await response.json();

        if (! result.success) {
            throw new Error((result.data && result.data.message) || messages.checkFailed);
        }

        return result.data;
    };

    /* Page lists */

    document.querySelectorAll('form[data-afa-inventory-form]').forEach((form) => {
        const rows = Array.from(form.querySelectorAll('[data-afa-row-checkbox]'));
        const selectAll = form.querySelector('[data-afa-select-all]');
        const buttons = form.querySelectorAll('[data-afa-bulk-submit]');
        const status = form.querySelector('[data-afa-selection-status]');

        const update = () => {
            const selected = rows.filter((row) => row.checked).length;
            selectAll.checked = rows.length > 0 && selected === rows.length;
            selectAll.indeterminate = selected > 0 && selected < rows.length;
            buttons.forEach((button) => { button.disabled = selected === 0; });
            status.textContent = selected > 0 ? messages.selected.replace('%d', selected) : '';
        };

        if (rows.length === 0) {
            form.querySelector('.afa-actions').hidden = true;
            return;
        }

        selectAll.addEventListener('change', () => {
            rows.forEach((row) => { row.checked = selectAll.checked; });
            update();
        });
        rows.forEach((row) => row.addEventListener('change', update));
        update();
    });

    // The two checks use the same server state, and one of them reloads the screen.
    const checkButtons = document.querySelectorAll('[data-afa-page-check] [data-afa-start], [data-afa-browser-check] [data-afa-start]');
    const available = Array.from(checkButtons).filter((button) => ! button.disabled);
    const lockChecks = (locked) => available.forEach((button) => { button.disabled = locked; });

    /* Page check: the server works in short batches until it is done. */

    document.querySelectorAll('[data-afa-page-check]').forEach((box) => {
        const button = box.querySelector('[data-afa-start]');
        const progress = box.querySelector('[data-afa-progress]');

        const run = async (restart) => {
            lockChecks(true);
            progress.textContent = messages.checkStarting;

            try {
                let state = await post('ask_first_analytics_check_step', restart ? { restart: '1' } : {});
                let stalled = 0;

                while (! state.done) {
                    progress.textContent = messages.checking
                        .replace('%1$d', Math.min(state.checked + 1, state.total)).replace('%2$d', state.total);
                    const before = state.checked;
                    await wait(500);
                    state = await post('ask_first_analytics_check_step');
                    stalled = state.checked === before ? stalled + 1 : 0;

                    if (stalled > 240) {
                        throw new Error(messages.checkFailed);
                    }
                }

                if (box.dataset.afaReload === '1' || restart) {
                    progress.textContent = messages.checkDone;
                    window.location.reload();
                    return;
                }
                progress.textContent = messages.checkDoneStay;
            } catch (error) {
                progress.textContent = error.message || messages.checkFailed;
            }
            lockChecks(false);
        };

        button.addEventListener('click', () => run(true));

        if (box.dataset.afaAutomatic === '1') {
            run(false);
        }
    });

    /* Browser check */

    document.querySelectorAll('[data-afa-browser-check]').forEach((box) => {
        const button = box.querySelector('[data-afa-start]');
        const progress = box.querySelector('[data-afa-progress]');
        const holder = box.querySelector('[data-afa-frame]');

        const matches = (address, hosts) => {
            let url;

            try {
                url = new URL(address);
            } catch (error) {
                return false;
            }

            return hosts.some((entry) => {
                const slash = entry.indexOf('/');
                const host = slash < 0 ? entry : entry.slice(0, slash);
                const path = slash < 0 ? '/' : entry.slice(slash);

                return (url.hostname === host || url.hostname.endsWith('.' + host)) && url.pathname.startsWith(path);
            });
        };

        const forget = (key) => {
            window.localStorage.removeItem(key);
            window.sessionStorage.removeItem(key + '_hold');
            window.sessionStorage.removeItem(key + '_revoked');
            document.cookie = key + '_hold=; Max-Age=0; path=/; SameSite=Lax';
        };

        const check = async () => {
            const plan = await post('ask_first_analytics_owner_check_start');
            const frame = document.createElement('iframe');
            const seen = {};
            frame.title = button.textContent;
            frame.inert = true;
            holder.replaceChildren(frame);
            forget(plan.storageKey);

            const loaded = () => new Promise((resolve) => {
                const timer = window.setTimeout(resolve, 30000);
                frame.addEventListener('load', () => {
                    window.clearTimeout(timer);
                    window.setTimeout(resolve, 1500);
                }, { once: true });
            });

            const requests = () => frame.contentWindow.performance.getEntriesByType('resource').map((entry) => entry.name)
                .concat(Array.from(frame.contentDocument.scripts, (script) => script.src).filter(Boolean));

            // Only names of known services leave the browser, never the full request list.
            const trackers = () => {
                const names = requests();

                return Object.keys(plan.trackers).filter((id) => names.some((name) => matches(name, plan.trackers[id])));
            };

            const look = () => {
                try {
                    const config = frame.contentDocument.getElementById('ask-first-analytics-config');

                    return config
                        ? { opened: true, allowed: JSON.parse(config.textContent).analyticsAllowed === true, trackers: trackers() }
                        : { opened: false };
                } catch (error) {
                    return { opened: false };
                }
            };

            const open = async (url) => {
                const ready = loaded();
                frame.src = url;
                await ready;

                return look();
            };

            const hits = () => requests()
                .filter((name) => matches(name, ['google-analytics.com', 'analytics.google.com', 'googletagmanager.com']) && new URL(name).pathname.endsWith('/collect'))
                .map((name) => {
                    const query = new URL(name).searchParams;

                    return Object.fromEntries(['tid', 'dl', 'dt', 'dr', 'en'].map((key) => [key, query.get(key) || '']));
                });

            progress.textContent = messages.browserBefore;
            seen.before = await open(plan.included);

            if (seen.before.opened && seen.before.allowed) {
                progress.textContent = messages.browserAllow;
                frame.contentDocument.querySelector('#ask-first-analytics [data-afa-action="grant"]').click();

                for (let attempt = 0; attempt < 20 && hits().length === 0; attempt += 1) {
                    await wait(500);
                }
                await wait(1000);
                seen.allowed = {
                    trackers: trackers(),
                    hits: hits(),
                    tag_loaded: Boolean(frame.contentDocument.querySelector('script[data-ask-first-analytics]')) &&
                        frame.contentWindow.performance.getEntriesByType('resource').some((entry) => matches(entry.name, ['googletagmanager.com/gtag/js'])),
                };

                if (plan.excluded) {
                    progress.textContent = messages.browserExcluded;
                    seen.excluded = await open(plan.excluded);
                    seen.held = await open(plan.included);
                    window.sessionStorage.removeItem(plan.storageKey + '_hold');
                    document.cookie = plan.storageKey + '_hold=; Max-Age=0; path=/; SameSite=Lax';
                }

                progress.textContent = messages.browserWithdraw;
                await open(plan.included);
                const reloaded = loaded();
                const panel = frame.contentDocument.querySelector('[data-afa-preferences]');
                frame.contentWindow.AskFirstAnalytics.openPreferences();
                panel.querySelector('input[value="denied"]').checked = true;
                panel.requestSubmit();
                await reloaded;
                seen.withdrawn = look();
                seen.withdrawn.state = frame.contentWindow.AskFirstAnalytics.getState();
                seen.withdrawn.cookies = (frame.contentDocument.cookie.match(/(?:^|; )_ga(?:_[^=]*)?=/g) || []).length;
            }

            forget(plan.storageKey);
            holder.replaceChildren();
            await post('ask_first_analytics_owner_check_save', { observations: JSON.stringify(seen) });
        };

        button.addEventListener('click', async () => {
            lockChecks(true);

            try {
                await check();
                progress.textContent = messages.checkDone;
                window.location.reload();
            } catch (error) {
                holder.replaceChildren();
                progress.textContent = error.message || messages.checkFailed;
                lockChecks(false);
            }
        });
    });

    /* Appearance */

    const channels = (color) => (color.match(/[\d.]+/g) || []).map(Number);
    const isClear = (color) => color === 'transparent' || (channels(color).length === 4 && channels(color)[3] < 0.5);
    const toHex = (color) => '#' + channels(color).slice(0, 3).map((value) => Math.round(value).toString(16).padStart(2, '0')).join('');
    const luminance = (hex) => [1, 3, 5].map((index) => parseInt(hex.slice(index, index + 2), 16) / 255)
        .map((value) => (value <= 0.04045 ? value / 12.92 : ((value + 0.055) / 1.055) ** 2.4))
        .reduce((sum, value, index) => sum + value * [0.2126, 0.7152, 0.0722][index], 0);
    const contrast = (first, second) => {
        const [light, dark] = [luminance(first), luminance(second)].sort((a, b) => b - a);

        return (light + 0.05) / (dark + 0.05);
    };
    const readableOn = (background) => (contrast('#1d2327', background) >= 4.5 ? '#1d2327'
        : (contrast('#ffffff', background) >= contrast('#000000', background) ? '#ffffff' : '#000000'));

    // Newer color notations are turned into plain RGB by drawing one pixel.
    const canvas = document.createElement('canvas').getContext('2d', { willReadFrequently: true });
    const plainColor = (color) => {
        if (/^rgba?\(/.test(color) || color === 'transparent') {
            return color;
        }
        canvas.clearRect(0, 0, 1, 1);
        canvas.fillStyle = color;
        canvas.fillRect(0, 0, 1, 1);
        const [red, green, blue, alpha] = canvas.getImageData(0, 0, 1, 1).data;

        return `rgba(${red}, ${green}, ${blue}, ${alpha / 255})`;
    };

    /** Reads the theme's own text, link, heading and button styles from the live page. */
    const sample = (view) => {
        const page = view.document;
        const probe = page.createElement('div');
        probe.innerHTML = '<div class="wp-block-button"><a class="wp-block-button__link wp-element-button" href="#">x</a></div>' +
            '<button type="submit">x</button><p>x</p><p><a href="#">x</a></p><h2>x</h2>';
        (page.querySelector('.entry-content, main') || page.body).appendChild(probe);
        const style = (selector) => view.getComputedStyle(probe.querySelector(selector));
        const color = (value) => toHex(plainColor(value));
        let surface = '#ffffff';

        for (let node = probe; node; node = node.parentElement) {
            const background = plainColor(view.getComputedStyle(node).backgroundColor);
            if (! isClear(background)) {
                surface = toHex(background);
                break;
            }
        }

        const button = ['.wp-element-button', 'button'].map(style).find((item) => ! isClear(plainColor(item.backgroundColor)));
        const text = color(style('p').color);
        const tokens = {
            surface,
            text,
            link: color(style('p a').color),
            'primary-bg': button ? color(button.backgroundColor) : text,
            'primary-text': button ? color(button.color) : surface,
            'font-body': style('p').fontFamily,
            'font-heading': style('h2').fontFamily,
            radius: String(Math.min(24, Math.round(parseFloat(button ? button.borderTopLeftRadius : '6') || 0))),
        };
        probe.remove();

        return tokens;
    };

    document.querySelectorAll('form[data-afa-appearance]').forEach((form) => {
        const preview = document.querySelector('[data-afa-preview]');
        const stage = preview.querySelector('[data-afa-stage]');
        const colors = form.querySelector('[data-afa-colors]');
        const verdict = form.querySelector('[data-afa-contrast]');
        const frame = document.createElement('iframe');
        const sizes = { desktop: [1280, 860], phone: [390, 760] };
        let size = 'desktop';
        let sampled = null;

        const field = (token) => form.querySelector(`[data-afa-token="${token}"]`);
        const choice = (name) => form.querySelector(`[data-afa-choice="${name}"]:checked`).value;
        const custom = Object.fromEntries(Array.from(form.querySelectorAll('[data-afa-token]'), (input) => [input.dataset.afaToken, input.value]));

        const fit = () => {
            const [width, height] = sizes[size];
            const scale = Math.min(1, stage.clientWidth / width);
            frame.width = width;
            frame.height = height;
            frame.style.transform = `scale(${scale})`;
            frame.style.marginLeft = `${Math.max(0, (stage.clientWidth - width * scale) / 2)}px`;
            stage.style.height = `${height * scale}px`;
        };

        const readable = (tokens) => {
            const result = { ...tokens };
            result.text = contrast(result.text, result.surface) < 4.5 ? readableOn(result.surface) : result.text;
            result.link = contrast(result.link, result.surface) < 4.5 ? result.text : result.link;
            result['primary-text'] = contrast(result['primary-text'], result['primary-bg']) < 4.5
                ? readableOn(result['primary-bg']) : result['primary-text'];

            return result;
        };

        const update = () => {
            const mode = choice('appearance');
            const chosen = mode === 'custom' ? custom : sampled;
            colors.hidden = mode !== 'custom';
            verdict.textContent = '';

            if (chosen && chosen.surface && mode !== 'neutral') {
                const clear = contrast(chosen.text, chosen.surface) >= 4.5;
                verdict.textContent = mode === 'custom' && ! clear ? messages.unreadable : messages.readable;
                Object.entries(readable(chosen)).forEach(([token, value]) => {
                    field(token).value = value;
                });
            }

            const page = frame.contentDocument;
            const root = page && page.getElementById('ask-first-analytics');

            if (! root) {
                return;
            }

            const styles = page.documentElement.style;
            Array.from(styles).filter((name) => name.startsWith('--afa-')).forEach((name) => styles.removeProperty(name));
            const neutral = { surface: '#fffdf8', text: '#1d2327', link: '#135e96', 'primary-bg': '#1d2327', 'primary-text': '#ffffff', 'font-body': 'inherit', 'font-heading': 'inherit', radius: '6' };
            const tokens = mode !== 'neutral' && chosen && chosen.surface ? readable(chosen) : neutral;
            Object.entries(tokens).forEach(([token, value]) => {
                styles.setProperty('--afa-' + token, token === 'radius' ? value + 'px' : value);
            });
            styles.setProperty('--afa-muted', mode === 'neutral' ? '#50575e' : tokens.text);
            styles.setProperty('--afa-border', `color-mix(in srgb, ${tokens.text} 60%, ${tokens.surface})`);

            root.className = `ask-first-analytics-root ask-first-analytics-root--prompt-${choice('prompt_variant')}`;
            const parts = { title: '[data-afa-part="title"]', description: '[data-afa-part="description"]', link: '[data-afa-part="policy"]', deny: '[data-afa-action="deny"]', grant: '[data-afa-action="grant"]' };
            form.querySelectorAll('[data-afa-text]').forEach((input) => {
                const target = root.querySelector('[data-afa-component="prompt"] ' + parts[input.dataset.afaText]);
                if (target) {
                    target.textContent = input.value.trim() || input.placeholder;
                }
            });
            // Visitors never see the floating control and the banner together.
            page.querySelectorAll('.ask-first-analytics-fallback').forEach((control) => {
                const position = choice('fallback_position');
                control.className = `ask-first-analytics-fallback ask-first-analytics-fallback--${position}` +
                    (position === 'footer' ? '' : ' ask-first-analytics-preview-hidden');
            });
        };

        frame.title = messages.previewTitle || 'Preview';
        frame.inert = true;
        frame.addEventListener('load', () => {
            try {
                if (! frame.contentDocument.getElementById('ask-first-analytics')) {
                    throw new Error('No banner in the page.');
                }
                sampled = sample(frame.contentWindow);
                Object.keys(sampled).forEach((token) => { custom[token] = custom[token] || sampled[token]; });
                form.querySelectorAll('[data-afa-color]').forEach((input) => { input.value = custom[input.dataset.afaColor]; });
                update();
            } catch (error) {
                stage.textContent = messages.previewFailed;
            }
        });
        frame.src = preview.dataset.afaPreviewUrl;
        stage.replaceChildren(frame);
        fit();
        window.addEventListener('resize', fit);

        form.querySelectorAll('[data-afa-color]').forEach((input) => input.addEventListener('input', () => {
            custom[input.dataset.afaColor] = input.value;
            custom.link = custom.text;
            custom['primary-text'] = readableOn(custom['primary-bg']);
            update();
        }));
        form.addEventListener('input', update);
        preview.querySelectorAll('[data-afa-size]').forEach((button) => button.addEventListener('click', () => {
            size = button.dataset.afaSize;
            preview.querySelectorAll('[data-afa-size]').forEach((other) => other.setAttribute('aria-pressed', String(other === button)));
            fit();
        }));
    });

    /* Developer test record */

    document.querySelectorAll('[data-afa-receipt-file]').forEach((input) => {
        const form = input.closest('form');
        const target = form && form.querySelector(input.getAttribute('data-afa-receipt-target'));
        const feedback = form && form.querySelector('[data-afa-receipt-feedback]');

        if (! target || ! feedback) {
            return;
        }

        const showFeedback = (message, error) => {
            feedback.hidden = false;
            feedback.textContent = message;
            feedback.classList.toggle('afa-receipt-feedback--error', error);
            feedback.classList.toggle('afa-receipt-feedback--success', ! error);
            input.setAttribute('aria-invalid', error ? 'true' : 'false');
        };

        input.addEventListener('change', async () => {
            const file = input.files[0];

            if (! file) {
                return;
            }

            if (file.size > 65536) {
                showFeedback(messages.receiptTooLarge || 'The receipt must be 64 KiB or smaller. The existing text has been kept.', true);
                return;
            }

            let contents;

            try {
                contents = await file.text();
            } catch (error) {
                if (input.files[0] === file) {
                    showFeedback(messages.receiptUnreadable || 'The file could not be read. Paste the receipt below instead.', true);
                }
                return;
            }

            if (input.files[0] !== file) {
                return;
            }

            try {
                const receipt = JSON.parse(contents);

                if (! receipt || typeof receipt !== 'object' || Array.isArray(receipt)) {
                    throw new Error('The receipt must be a JSON object.');
                }
            } catch (error) {
                showFeedback(messages.receiptInvalid || 'Choose a valid JSON object receipt. The existing text has been kept.', true);
                return;
            }

            target.value = contents;
            target.dispatchEvent(new Event('input', { bubbles: true }));
            target.dispatchEvent(new Event('change', { bubbles: true }));
            showFeedback(messages.receiptLoaded || 'Receipt loaded. Save the verification record to validate it.', false);
        });
    });

    document.querySelectorAll('form[data-afa-autosave]').forEach((form) => {
        form.querySelector('[data-afa-autosave-button]')?.setAttribute('hidden', '');
        form.addEventListener('change', () => form.requestSubmit());
    });

    document.querySelectorAll('form[data-afa-confirm]').forEach((form) => {
        form.addEventListener('submit', (event) => {
            const message = form.getAttribute('data-afa-confirm');

            if (message && ! window.confirm(message)) {
                event.preventDefault();
            }
        });
    });
})();
