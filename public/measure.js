/**
 * Measures colours and font sizes on the finished pages. Every page is loaded in an
 * invisible frame that has no access to the back end. This only works for pages with the
 * same address as the back end.
 */
(() => {
    // Addresses are never taken from the attributes of an element, because other pages of the
    // back end can show HTML that somebody else has written
    const SCRIPT = document.currentScript.src;

    if (window.redaktionscheckMeasure) {
        // The back end replaces pages without loading them again, so after an update the
        // script of the previous version would stay
        if (window.redaktionscheckMeasure !== SCRIPT) {
            location.reload();
        }

        return;
    }

    window.redaktionscheckMeasure = SCRIPT;

    // Themes often use other sizes and colours on small screens
    const WIDTHS = { desktop: 1280, mobile: 390 };
    const HEIGHT = 900;
    const PARALLEL = 4;
    const LOAD_TIMEOUT = 20000;
    const MEASURE_TIMEOUT = 60000;
    const MAX_FINDINGS = 1000;

    /**
     * Returns the address of another file of this version, so that the browser does not use an old one.
     */
    const asset = (path) => new URL(path + new URL(SCRIPT).search, SCRIPT).href;

    const SCRIPTS = [asset('axe/axe.min.js'), asset('measure-page.js')];

    /**
     * Returns the section and the address of its route, but only in the dashboard.
     */
    const findSection = (id) => {
        const section = document.querySelector(`.redaktionscheck > #${id}`);
        const dashboard = location.pathname.replace(/\/$/, '');

        return section && dashboard.endsWith('/redaktionscheck') ? { section, dashboard } : null;
    };

    /**
     * Loads the page like a visitor who is not logged in. The cookies are only sent if the
     * whole website has a password, because the browser adds it in the same way.
     */
    const fetchPage = async (url, type = 'text/html') => {
        const options = { headers: { Accept: type }, signal: AbortSignal.timeout(LOAD_TIMEOUT) };
        const response = await fetch(url, { ...options, credentials: 'omit' });

        return 401 === response.status && /^(?:basic|digest)\b/i.test(response.headers.get('WWW-Authenticate') ?? '')
            ? fetch(url, { ...options, credentials: 'same-origin' })
            : response;
    };

    const isPublic = (url, dashboard) => {
        const { origin, pathname } = new URL(url, location.href);
        const backend = dashboard.replace(/\/redaktionscheck$/, '');

        return origin === location.origin && pathname !== backend && !pathname.startsWith(`${backend}/`);
    };

    /**
     * Some servers do not allow frames without an address of their own to load style sheets and
     * scripts. The dashboard can load these files, so they become part of the page.
     */
    const createEmbedder = (dashboard) => {
        const files = new Map();

        // The scripts of the page can read the files, so never load anything from the back end
        const isAllowed = (url) => SCRIPTS.includes(url) || isPublic(url, dashboard);

        const toDataUrl = (text, type) => new Promise((resolve, reject) => {
            const reader = new FileReader();
            reader.addEventListener('load', () => resolve(reader.result));
            reader.addEventListener('error', () => reject(reader.error));
            reader.readAsDataURL(new Blob([text], { type: `${type};charset=utf-8` }));
        });

        const prepareCss = async (text, url, depth) => {
            let css = text.replace(/url\(\s*(["']?)(?!["'#]|data:)([^"')]+)\1\s*\)/gi, (match, quote, path) => {
                try {
                    return `url("${new URL(path.trim(), url).href}")`;
                } catch {
                    return match;
                }
            });

            for (const [match, , path] of css.matchAll(/@import\s+(?:url\()?(["'])([^"']+)\1\)?/gi)) {
                const file = depth < 5 ? await embed(new URL(path, url).href, true, depth + 1) : null;

                if (file) {
                    css = css.replace(match, () => `@import url("${file}")`);
                }
            }

            return css;
        };

        const load = async (url, isCss, depth) => {
            try {
                const response = await fetchPage(url, '*/*');

                if (!response.ok || !isAllowed(response.url)) {
                    return null;
                }

                const text = await response.text();

                return isCss ? await toDataUrl(await prepareCss(text, response.url, depth), 'text/css') : await toDataUrl(text, 'text/javascript');
            } catch {
                return null;
            }
        };

        /**
         * Returns null for files of other websites and files that cannot be loaded.
         */
        const embed = (url, isCss = false, depth = 0) => {
            if (!isAllowed(url)) {
                return Promise.resolve(null);
            }

            if (!files.has(url)) {
                files.set(url, load(url, isCss, depth));
            }

            return files.get(url);
        };

        const embedAll = (page, base) => Promise.all([...page.querySelectorAll('link[rel~="stylesheet"][href], script[src]')].map(async (element) => {
            const name = 'link' === element.localName ? 'href' : 'src';

            try {
                const file = await embed(new URL(element.getAttribute(name), base).href, 'href' === name);

                if (file) {
                    element.setAttribute(name, file);
                    element.removeAttribute('integrity');
                }
            } catch {
                // The address is invalid
            }
        }));

        return { embed, embedAll };
    };

    /**
     * The frames inherit the policy of the dashboard, and the files can have one as well.
     */
    const needsEmbedder = async (response) => /require-corp/i.test(response.headers.get('Cross-Origin-Embedder-Policy') ?? '')
        || /same-/i.test((await fetch(SCRIPT, { method: 'HEAD' }).catch(() => null))?.headers.get('Cross-Origin-Resource-Policy') ?? '');

    /**
     * Prepares the page so that it can be shown in a frame without its own address.
     */
    const loadPage = async (url, dashboard, embedder) => {
        const response = await fetchPage(url);

        // Do not measure error pages or other websites
        if (!response.ok || !isPublic(response.url, dashboard) || !response.headers.get('Content-Type')?.includes('html')) {
            throw new Error('The page cannot be loaded.');
        }

        let html = await response.text();
        const page = new DOMParser().parseFromString(html, 'text/html');
        const base = new URL(page.querySelector('base[href]')?.getAttribute('href') ?? '', response.url).href;
        const head = document.createElement('head');

        head.append(Object.assign(document.createElement('base'), { href: base }));

        for (const script of SCRIPTS) {
            head.append(Object.assign(document.createElement('script'), { src: await embedder?.embed(script) ?? script }));
        }

        if (embedder) {
            await embedder.embedAll(page, base);
            html = page.documentElement.outerHTML;
        }

        // The browser adds these elements to the head of the page
        return `<!DOCTYPE html>${head.innerHTML}${html}`;
    };

    const loadFrame = (html, container) => new Promise((resolve) => {
        const frame = document.createElement('iframe');

        // Never add "allow-same-origin", because the scripts of the page could then use the
        // back end with the permissions of the current user
        frame.setAttribute('sandbox', 'allow-scripts');
        frame.setAttribute('allow', "autoplay 'none'");
        frame.tabIndex = -1;
        frame.width = WIDTHS.desktop;
        frame.height = HEIGHT;
        frame.srcdoc = html;

        const timeout = setTimeout(() => resolve(frame), LOAD_TIMEOUT);

        frame.addEventListener('load', () => {
            clearTimeout(timeout);
            resolve(frame);
        }, { once: true });

        container.append(frame);
    });

    /**
     * Asks the script in the frame, see measure-page.js. The answer is not trusted, because
     * it could also come from another script of the page.
     */
    const askFrame = (frame, minimum) => new Promise((resolve, reject) => {
        const { port1, port2 } = new MessageChannel();
        const timeout = setTimeout(() => {
            port1.close();
            reject(new Error('The page does not answer.'));
        }, MEASURE_TIMEOUT);

        port1.onmessage = ({ data }) => {
            clearTimeout(timeout);
            port1.close();

            if (Array.isArray(data?.findings)) {
                resolve({ unclear: Number(data.unclear) || 0, findings: data.findings.slice(0, MAX_FINDINGS) });
            } else {
                reject(new Error(data?.error ?? 'The answer is invalid.'));
            }
        };

        // The frame has no origin that could be named here. The message contains no secrets, and only
        // the port that comes with it can answer.
        frame.contentWindow.postMessage({ redaktionscheck: true, minimum }, '*', [port2]);
    });

    const measurePage = async (html, options) => {
        const frame = await loadFrame(html, options.container);

        try {
            const result = { unclear: 0, findings: [] };

            for (const [device, width] of Object.entries(WIDTHS)) {
                frame.width = width;

                const { unclear, findings } = await askFrame(frame, options.minimum);

                // The same texts are unclear on both devices
                result.unclear = Math.max(result.unclear, unclear);
                result.findings.push(...findings.map((finding) => ({ ...finding, device })));
                options.onDevice();
            }

            return result;
        } finally {
            frame.remove();
        }
    };

    /**
     * Shows how much of the work is done.
     */
    const createProgress = (section) => {
        const element = section.querySelector('[data-rc-progress]');
        const bar = element.querySelector('[role="progressbar"]');

        const set = (share) => {
            // Only the finished work is 100 percent
            const percent = Math.floor(Math.min(1, Math.max(0, share)) * 100);

            bar.setAttribute('aria-valuenow', percent);
            bar.firstElementChild.style.width = `${percent}%`;
            bar.nextElementSibling.textContent = `${percent} %`;
        };

        return {
            set,
            start: () => { set(0); element.hidden = false; },
            stop: () => { element.hidden = true; },
        };
    };

    /**
     * Runs a limited number of tasks at the same time and starts the others later.
     */
    const createLimiter = (limit) => {
        const waiting = [];
        let active = 0;

        const next = () => {
            while (active < limit && waiting.length) {
                ++active;
                waiting.shift()().finally(() => {
                    --active;
                    next();
                });
            }
        };

        return (task) => new Promise((resolve, reject) => {
            waiting.push(() => task().then(resolve, reject));
            next();
        });
    };

    const measure = async ({ section, dashboard }) => {
        const status = section.querySelector('[data-rc-status]');
        const start = section.querySelector('[data-rc-measure]');
        const cancel = section.querySelector('[data-rc-cancel]');
        const bar = createProgress(section);
        const container = document.createElement('div');
        const url = `${dashboard}/measurement`;
        const { token, minimum, textProgress, textSaving, textError, textNone } = section.dataset;

        const previous = status.textContent;
        const groups = new Map();
        const failed = [];
        let unclear = 0;
        let done = 0;
        let measured = 0;
        let cancelled = false;

        const stop = () => { cancelled = true; };

        container.className = 'rc-frames';
        container.setAttribute('aria-hidden', 'true');
        container.inert = true;
        section.append(container);
        start.disabled = true;
        cancel.hidden = false;
        bar.start();
        cancel.addEventListener('click', stop);

        try {
            const response = await fetch(url, { headers: { Accept: 'application/json' } });

            if (!response.ok) {
                throw new Error(response.statusText);
            }

            const { total, pages } = await response.json();
            const embedder = await needsEmbedder(response) ? createEmbedder(dashboard) : null;
            const limit = createLimiter(PARALLEL);
            const loading = [];
            const devices = Object.keys(WIDTHS).length;
            let next = 0;
            let steps = 0;

            const progress = () => {
                status.textContent = textProgress.replace('%done%', done).replace('%total%', pages.length);
                bar.set(steps / (pages.length * devices));
            };

            // The next pages are already loaded while the others are measured
            const load = (index) => loading[index] ??= limit(async () => {
                if (cancelled || !section.isConnected) {
                    return '';
                }

                if (!isPublic(pages[index].url, dashboard)) {
                    throw new Error('The page has another address.');
                }

                return loadPage(pages[index].url, dashboard, embedder);
            });

            const work = async () => {
                // The section is gone if somebody opens another page of the back end
                while (next < pages.length && !cancelled && section.isConnected) {
                    const index = next++;
                    const page = pages[index];
                    const target = new URL(page.url, location.href);

                    for (let i = index; i < Math.min(index + PARALLEL, pages.length); ++i) {
                        // Errors are handled when it is the turn of the page
                        load(i).catch(() => {});
                    }

                    try {
                        const html = await load(index);

                        // The page is not needed any more, and there can be many of them
                        loading[index] = Promise.resolve('');

                        if (cancelled || !section.isConnected) {
                            break;
                        }

                        const result = await measurePage(html, {
                            container,
                            minimum: parseInt(minimum, 10),
                            onDevice: () => {
                                ++steps;
                                progress();
                            },
                        });

                        ++measured;
                        unclear += result.unclear;

                        for (const { device, article, ...finding } of result.findings) {
                            const key = [finding.type, finding.selector, finding.color, finding.background, finding.size].join('|');
                            const group = groups.get(key) ?? { ...finding, devices: new Set(), articles: new Set(), pages: new Map() };

                            group.devices.add(device);
                            group.articles.add(article);
                            group.pages.set(target.pathname + target.search, page.title);
                            groups.set(key, group);
                        }
                    } catch (error) {
                        console.warn(`Redaktionscheck: ${page.url}`, error);
                        failed.push(page.title);
                    }

                    // Pages that cannot be measured are done as well
                    steps = Math.max(steps, ++done * devices);
                    progress();
                }
            };

            progress();
            await Promise.all(Array.from({ length: PARALLEL }, work));

            if (!section.isConnected) {
                return;
            }

            // Keep the previous result instead of an incomplete one
            if (cancelled) {
                status.textContent = previous;

                return;
            }

            if (!measured) {
                status.textContent = textNone;

                return;
            }

            status.textContent = textSaving;

            const body = new FormData();
            body.set('REQUEST_TOKEN', token);
            body.set('result', JSON.stringify({
                pages: measured,
                total,
                unclear,
                failed,
                findings: [...groups.values()].map((group) => ({ ...group, devices: [...group.devices], articles: [...group.articles], pages: [...group.pages].map(([path, title]) => ({ url: path, title })) })),
            }));

            const saved = await fetch(url, { method: 'POST', body });

            if (!saved.ok) {
                throw new Error(saved.statusText);
            }

            location.hash = 'rc-design';
            location.reload();
        } catch (error) {
            console.error(error);
            status.textContent = textError;
        } finally {
            container.remove();
            bar.stop();
            cancel.removeEventListener('click', stop);
            cancel.hidden = true;
            start.disabled = false;
        }
    };

    document.addEventListener('click', (event) => {
        const button = event.target.closest?.('[data-rc-measure]');
        const found = button && findSection('rc-design');

        if (found?.section.contains(button)) {
            measure(found);
        }
    });
})();
