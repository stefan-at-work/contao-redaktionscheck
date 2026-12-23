/**
 * Measures colours and font sizes on the finished pages. Every page is loaded in an
 * invisible frame that has no access to the back end. This only works for pages with the
 * same address as the back end.
 */
(() => {
    if (window.redaktionscheckMeasure) {
        return;
    }

    window.redaktionscheckMeasure = true;

    // Themes often use other sizes and colours on small screens
    const WIDTHS = { desktop: 1280, mobile: 390 };
    const HEIGHT = 900;
    const PARALLEL = 2;
    const LOAD_TIMEOUT = 20000;
    const MEASURE_TIMEOUT = 60000;
    const MAX_FINDINGS = 1000;

    // Addresses are never taken from the attributes of an element, because other pages of the
    // back end can show HTML that somebody else has written
    const SCRIPT = document.currentScript.src;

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
    const fetchPage = async (url) => {
        const options = { headers: { Accept: 'text/html' }, signal: AbortSignal.timeout(LOAD_TIMEOUT) };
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
     * Prepares the page so that it can be shown in a frame without its own address.
     */
    const loadPage = async (url, dashboard) => {
        const response = await fetchPage(url);

        // Do not measure error pages or other websites
        if (!response.ok || !isPublic(response.url, dashboard) || !response.headers.get('Content-Type')?.includes('html')) {
            throw new Error('The page cannot be loaded.');
        }

        const html = await response.text();
        const base = new DOMParser().parseFromString(html, 'text/html').querySelector('base[href]')?.getAttribute('href') ?? '';
        const head = document.createElement('head');

        head.append(Object.assign(document.createElement('base'), { href: new URL(base, response.url).href }));

        for (const script of ['axe/axe.min.js', 'measure-page.js']) {
            head.append(Object.assign(document.createElement('script'), { src: new URL(script, SCRIPT).href }));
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

    const measurePage = async ({ url }, options) => {
        const frame = await loadFrame(await loadPage(url, options.dashboard), options.container);

        try {
            const result = { unclear: 0, findings: [] };

            for (const [device, width] of Object.entries(WIDTHS)) {
                frame.width = width;

                const { unclear, findings } = await askFrame(frame, options.minimum);

                // The same texts are unclear on both devices
                result.unclear = Math.max(result.unclear, unclear);
                result.findings.push(...findings.map((finding) => ({ ...finding, device })));
            }

            return result;
        } finally {
            frame.remove();
        }
    };

    const measure = async ({ section, dashboard }) => {
        const status = section.querySelector('[data-rc-status]');
        const start = section.querySelector('[data-rc-measure]');
        const cancel = section.querySelector('[data-rc-cancel]');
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
        cancel.addEventListener('click', stop);

        try {
            const response = await fetch(url, { headers: { Accept: 'application/json' } });

            if (!response.ok) {
                throw new Error(response.statusText);
            }

            const { total, pages } = await response.json();
            const queue = [...pages];
            const progress = () => { status.textContent = textProgress.replace('%done%', done).replace('%total%', pages.length); };

            const work = async () => {
                // The section is gone if somebody opens another page of the back end
                while (queue.length && !cancelled && section.isConnected) {
                    const page = queue.shift();
                    const target = new URL(page.url, location.href);

                    try {
                        if (!isPublic(target, dashboard)) {
                            throw new Error('The page has another address.');
                        }

                        const result = await measurePage(page, { container, dashboard, minimum: parseInt(minimum, 10) });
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

                    ++done;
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
