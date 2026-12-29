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
        // Ticked while this script was still loading.
        if (selectAll.checked) {
            rows.forEach((row) => { row.checked = true; });
        }
        update();
    });

    // The two checks use the same server state, and one of them reloads the screen, so only one may run.
    // The buttons arrive disabled, because a click before this script runs would be lost.
    const available = document.querySelectorAll('[data-afa-start="1"]');
    const lockChecks = (locked) => available.forEach((button) => { button.disabled = locked; });
    lockChecks(false);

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
            window.sessionStorage.removeItem(key + '_later');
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

            // Optimizers can hold the banner's script back until somebody moves the mouse, which never happens here.
            const running = async () => {
                for (let attempt = 0; attempt < 20 && ! frame.contentWindow.AskFirstAnalytics; attempt += 1) {
                    await wait(500);
                }

                return Boolean(frame.contentWindow.AskFirstAnalytics);
            };

            progress.textContent = messages.browserBefore;
            seen.before = await open(plan.included);
            seen.before.running = Boolean(seen.before.opened) && await running();

            if (seen.before.opened && seen.before.allowed && seen.before.running) {
                progress.textContent = messages.browserAllow;
                frame.contentDocument.querySelector('#ask-first-analytics [data-afa-action="grant"]').click();

                for (let attempt = 0; attempt < 30 && hits().length === 0 && ! frame.contentWindow.AskFirstAnalytics.getStopReason(); attempt += 1) {
                    await wait(500);
                }
                await wait(1000);
                seen.allowed = {
                    trackers: trackers(),
                    hits: hits(),
                    stopped: frame.contentWindow.AskFirstAnalytics.getStopReason(),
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
                // A delayed script can start on one page and not on the next.
                seen.before.running = await running();
                if (seen.before.running) {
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

    const colorNames = ['surface', 'text', 'link', 'primary-bg', 'primary-text'];
    const neutralColors = { surface: '#fffdf8', text: '#1d2327', link: '#135e96', 'primary-bg': '#1d2327', 'primary-text': '#ffffff' };

    const readable = (tokens) => {
        const result = { ...tokens };
        result.text = contrast(result.text, result.surface) < 4.5 ? readableOn(result.surface) : result.text;
        result.link = contrast(result.link, result.surface) < 4.5 ? result.text : result.link;
        result['primary-text'] = contrast(result['primary-text'], result['primary-bg']) < 4.5
            ? readableOn(result['primary-bg']) : result['primary-text'];

        return result;
    };

    const lighter = (hex) => '#' + [1, 3, 5].map((index) => parseInt(hex.slice(index, index + 2), 16))
        .map((value) => Math.round(value + (255 - value) * 0.2).toString(16).padStart(2, '0')).join('');

    /** Same steps as Ask_First_Analytics_Appearance::dark(), so the preview shows what will be saved. */
    const dark = (tokens) => {
        const result = { ...tokens };
        if (luminance(tokens.surface) < 0.18) {
            return readable(result);
        }
        const depth = luminance(tokens.text);
        result.surface = depth >= 0.004 && depth <= 0.04 ? tokens.text : neutralColors.text;
        result.text = tokens.surface;
        for (let step = 0; step < 10 && contrast(result.link, result.surface) < 4.5; step += 1) {
            result.link = lighter(result.link);
        }
        if (contrast(result['primary-bg'], result.surface) < 3) {
            result['primary-bg'] = tokens.surface;
            result['primary-text'] = result.surface;
        }

        return readable(result);
    };

    /** The strongest shadow the page uses on something larger than an icon, as one of our own levels. */
    const sampleShadow = (view) => {
        let strength = 0;
        Array.from(view.document.body.querySelectorAll('*')).slice(0, 1500).forEach((node) => {
            const value = view.getComputedStyle(node).boxShadow;
            if (value === 'none' || node.closest('.ask-first-analytics-root, .ask-first-analytics-fallback') || node.offsetWidth < 100) {
                return;
            }
            value.split(/,(?![^(]*\))/).filter((layer) => ! layer.includes('inset')).forEach((layer) => {
                const blur = Number((layer.replace(/[a-z-]+\([^)]*\)/, '').match(/-?[\d.]+(?=px)/g) || [])[2] || 0);
                const color = channels(plainColor((layer.match(/[a-z-]+\([^)]*\)/) || ['rgb(0, 0, 0)'])[0]));
                strength = Math.max(strength, blur * (color.length === 4 ? color[3] : 1));
            });
        });

        return strength < 0.5 ? 'none' : (strength < 4 ? 'soft' : (strength < 14 ? 'medium' : 'strong'));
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
        const corner = Math.round(parseFloat(button ? button.borderTopLeftRadius : '6') || 0);
        const tokens = {
            surface,
            text,
            link: color(style('p a').color),
            'primary-bg': button ? color(button.backgroundColor) : text,
            'primary-text': button ? color(button.color) : surface,
            'font-body': style('p').fontFamily,
            'font-heading': style('h2').fontFamily,
            'text-size': String(Math.min(20, Math.max(14, Math.round(parseFloat(style('p').fontSize) || 16)))),
            radius: String(Math.min(24, corner)),
            'button-radius': String(Math.min(32, corner)),
            shadow: sampleShadow(view),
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
        const custom = Object.fromEntries(colorNames.map((token) => [token, field(token).value]));
        const presets = messages.presets;
        const adjusted = (name) => form.querySelector(`[data-afa-adjust="${name}"]`).value;
        const schemes = preview.querySelector('[data-afa-schemes]');
        let night = false;
        let motion = '';

        /** What the site uses, or the plugin's own value in neutral style. */
        const base = (name) => (choice('appearance') !== 'neutral' && sampled ? sampled[name] : presets.neutral[name]);

        const showAdjustments = () => {
            form.querySelectorAll('[data-afa-range]').forEach((range) => {
                const name = range.dataset.afaRange;
                const own = adjusted(name) !== '';
                range.value = own ? adjusted(name) : base(name);
                form.querySelector(`[data-afa-value="${name}"]`).textContent = own
                    ? `${range.value} px` : messages.fromSite.replace('%s', `${range.value} px`);
                form.querySelector(`[data-afa-reset="${name}"]`).hidden = ! own;
            });
            const shadow = form.querySelector('[data-afa-adjust="shadow"]');
            const named = Array.from(shadow.options).find((option) => option.value === base('shadow'));
            shadow.options[0].textContent = messages.fromSite.replace('%s', named ? named.textContent.toLowerCase() : '');
        };

        const drawMedia = (page, root) => {
            const content = root.querySelector('[data-afa-component="prompt"] .ask-first-analytics-panel__content');
            const media = choice('banner_media');
            const template = form.querySelector(`template[data-afa-media="${media}"]`);
            content.querySelectorAll('[data-afa-part="media"]').forEach((node) => node.remove());
            form.querySelector('[data-afa-image]').hidden = media !== 'image';
            if (! template || (template.content.querySelector('img') && ! template.content.querySelector('img').getAttribute('src'))) {
                return false;
            }
            content.prepend(page.importNode(template.content, true));

            return true;
        };

        const fit = () => {
            const [width, height] = sizes[size];
            const scale = Math.min(1, stage.clientWidth / width);
            frame.width = width;
            frame.height = height;
            frame.style.transform = `scale(${scale})`;
            frame.style.marginLeft = `${Math.max(0, (stage.clientWidth - width * scale) / 2)}px`;
            stage.style.height = `${height * scale}px`;
        };

        const update = () => {
            const mode = choice('appearance');
            const chosen = mode === 'custom' && custom.surface ? custom : sampled;
            const scheme = choice('appearance_scheme');
            const variant = choice('prompt_variant');
            colors.hidden = mode !== 'custom';
            verdict.textContent = '';
            schemes.hidden = scheme !== 'auto';
            form.querySelector('[data-afa-modal-note]').hidden = variant !== 'modal';
            form.querySelector('[data-afa-scheme-note]').hidden = scheme !== 'auto';
            showAdjustments();

            if (sampled) {
                Object.keys(sampled).filter((token) => ! colorNames.includes(token)).forEach((token) => {
                    field(token).value = sampled[token];
                });
            }
            if (chosen && mode !== 'neutral') {
                const clear = contrast(chosen.text, chosen.surface) >= 4.5;
                verdict.textContent = mode === 'custom' && ! clear ? messages.unreadable : messages.readable;
                const safe = readable(chosen);
                colorNames.forEach((token) => { field(token).value = safe[token]; });
            }

            const page = frame.contentDocument;
            const root = page && page.getElementById('ask-first-analytics');

            if (! root) {
                return;
            }

            const styles = page.documentElement.style;
            Array.from(styles).filter((name) => name.startsWith('--afa-')).forEach((name) => styles.removeProperty(name));
            const set = (name, value) => styles.setProperty('--afa-' + name, value);
            const light = mode !== 'neutral' && chosen ? readable(chosen) : neutralColors;
            const isDark = scheme === 'dark' || (scheme === 'auto' && night);
            const shown = isDark ? dark(light) : light;
            colorNames.forEach((token) => set(token, shown[token]));
            ['surface-elevated', 'secondary-bg'].forEach((token) => set(token, shown.surface));
            set('secondary-text', shown.text);
            set('focus', shown.link);
            set('muted', mode === 'neutral' && ! isDark ? '#50575e' : shown.text);
            set('border', `color-mix(in srgb, ${shown.text} 60%, ${shown.surface})`);
            set('color-scheme', isDark ? 'dark' : 'light');
            const keepsLight = isDark && luminance(light.surface) >= 0.18;
            set('media-bg', keepsLight ? light.surface : 'transparent');
            set('media-padding', keepsLight ? '6px 8px' : '0');

            const site = sampled || { 'font-body': 'inherit', 'font-heading': 'inherit' };
            const own = mode === 'neutral' ? { 'font-body': 'inherit', 'font-heading': 'inherit' } : site;
            const fonts = {
                body: [site['font-body'], site['font-body']],
                heading: [site['font-heading'], site['font-heading']],
                system: [presets.systemFont, presets.systemFont],
            }[adjusted('font')] || [own['font-body'], own['font-heading']];
            set('font-body', fonts[0]);
            set('font-heading', fonts[1]);
            set('font-size', (adjusted('text-size') || base('text-size')) + 'px');
            set('radius', (adjusted('radius') || base('radius')) + 'px');
            set('button-radius', (adjusted('button-radius') || base('button-radius')) + 'px');
            const shadows = presets.shadows[adjusted('shadow') || base('shadow')];
            set('shadow', shadows[0]);
            set('prompt-shadow', shadows[1]);
            Object.entries(presets.sizes[adjusted('size') || 'medium']).forEach(([name, value]) => set(name, value));

            const classes = ['ask-first-analytics-root', 'ask-first-analytics-preview-backdrop', `ask-first-analytics-root--prompt-${variant}`];
            if (drawMedia(page, root)) {
                classes.push('ask-first-analytics-root--media');
            }
            // Plays once when the animation or the layout changes, not on every keystroke.
            const moving = choice('banner_motion') + variant;
            if (moving !== motion) {
                motion = moving;
                root.className = classes.join(' ');
                void root.offsetWidth;
            }
            if (choice('banner_motion') !== 'none') {
                classes.push(`ask-first-analytics-root--motion-${choice('banner_motion')}`);
            }
            root.className = classes.join(' ');
            const parts = { title: '[data-afa-part="title"]', description: '[data-afa-part="description"]', link: '[data-afa-part="policy"]', deny: '[data-afa-action="deny"]', grant: '[data-afa-action="grant"]' };
            form.querySelectorAll('[data-afa-text]').forEach((input) => {
                const target = root.querySelector('[data-afa-component="prompt"] ' + parts[input.dataset.afaText]);
                if (target) {
                    target.textContent = input.value.trim() || input.placeholder;
                }
            });
            page.documentElement.classList.toggle('ask-first-analytics-prompt-visible', variant === 'banner');
            page.documentElement.classList.toggle('ask-first-analytics-prompt-top', variant === 'bar-top');
            set('prompt-height', Math.ceil(root.querySelector('[data-afa-component="prompt"]').offsetHeight) + 'px');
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
                colorNames.forEach((token) => { custom[token] = custom[token] || sampled[token]; });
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
        form.querySelectorAll('[data-afa-range]').forEach((range) => range.addEventListener('input', () => {
            form.querySelector(`[data-afa-adjust="${range.dataset.afaRange}"]`).value = range.value;
        }));
        form.querySelectorAll('[data-afa-reset]').forEach((button) => button.addEventListener('click', () => {
            const name = button.dataset.afaReset;
            form.querySelector(`[data-afa-adjust="${name}"]`).value = '';
            update();
            form.querySelector(`[data-afa-range="${name}"]`).focus();
        }));
        form.addEventListener('input', update);
        preview.querySelectorAll('[data-afa-night]').forEach((button) => button.addEventListener('click', () => {
            night = button.dataset.afaNight === '1';
            preview.querySelectorAll('[data-afa-night]').forEach((other) => other.setAttribute('aria-pressed', String(other === button)));
            update();
        }));

        let library = null;
        form.querySelector('[data-afa-pick]').addEventListener('click', () => {
            if (! window.wp || ! window.wp.media) {
                return;
            }
            library = library || window.wp.media({ title: messages.pickImage, library: { type: 'image' }, multiple: false });
            library.off('select').on('select', () => {
                const image = library.state().get('selection').first().toJSON();
                form.querySelector('[data-afa-image-id]').value = image.id;
                form.querySelector('template[data-afa-media="image"]').content.querySelector('img')
                    .setAttribute('src', ((image.sizes && image.sizes.medium) || image).url);
                update();
            });
            library.open();
        });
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
