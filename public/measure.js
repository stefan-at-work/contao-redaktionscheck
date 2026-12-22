/**
 * Measures colours and font sizes on the finished pages. Every page is loaded in an
 * invisible frame. This only works for pages with the same address as the back end.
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
    const IGNORED = ['.sf-toolbar', '.sf-minitoolbar', '#contao-preview-toolbar', '.cto-toolbar'];

    const wait = (milliseconds) => new Promise((resolve) => { setTimeout(resolve, milliseconds); });
    const squish = (text) => text.replace(/[\s\u00a0]+/g, ' ').trim();

    const loadFrame = (url, container) => new Promise((resolve, reject) => {
        const frame = document.createElement('iframe');

        // Without permission to open dialogs or to leave the back end
        frame.setAttribute('sandbox', 'allow-same-origin allow-scripts');
        frame.setAttribute('allow', "autoplay 'none'");
        frame.tabIndex = -1;
        frame.width = WIDTHS.desktop;
        frame.height = HEIGHT;
        frame.src = url;

        const timeout = setTimeout(() => finish(), LOAD_TIMEOUT);

        const finish = () => {
            clearTimeout(timeout);

            let loaded = false;

            try {
                // The document is not accessible if the page redirects to another website
                loaded = frame.contentDocument?.body && 'about:blank' !== frame.contentWindow.location.href
                    // Do not measure error pages
                    && !(frame.contentWindow.performance.getEntriesByType('navigation')[0]?.responseStatus >= 400);
            } catch {}

            if (loaded) {
                resolve(frame);
            } else {
                frame.remove();
                reject(new Error('The page cannot be loaded.'));
            }
        };

        frame.addEventListener('load', finish, { once: true });
        container.append(frame);
    });

    const disableAnimations = async (page) => {
        const { document: content } = page;

        try {
            // Texts that fade in would have the wrong colour. Unlike a style element,
            // this is not blocked by a content security policy.
            const styles = new page.CSSStyleSheet();
            styles.replaceSync('*, *::before, *::after { animation: none !important; transition: none !important; }');
            content.adoptedStyleSheets = [...content.adoptedStyleSheets, styles];
        } catch {}

        await Promise.race([content.fonts?.ready, wait(3000)]);
    };

    const showContents = async (page) => {
        const { document: content } = page;

        // Some contents only appear while scrolling
        for (let top = 0, i = 0; top < content.documentElement.scrollHeight && i < 30; top += HEIGHT, ++i) {
            page.scrollTo(0, top);
            await wait(40);
        }

        page.scrollTo(0, 0);
        await wait(300);
    };

    const loadAxe = (page, url) => new Promise((resolve, reject) => {
        const script = page.document.createElement('script');
        const nonce = [...page.document.scripts].find((element) => element.nonce)?.nonce;

        if (nonce) {
            script.nonce = nonce;
        }

        script.src = url;
        script.addEventListener('load', () => resolve(page.axe));
        script.addEventListener('error', () => reject(new Error('The page does not allow scripts.')));
        page.document.head.append(script);
    });

    /**
     * Describes the element in a way that is the same on every page.
     */
    const describe = (element) => {
        const name = (node) => node.localName + [...node.classList]
            .filter((value) => !/\d{2,}|^(?:first|last|even|odd|active|trail|block)$/.test(value))
            .slice(0, 2)
            .map((value) => `.${value}`)
            .join('');

        const names = [name(element)];

        for (let parent = element.parentElement; parent && names.length < 3 && 'body' !== parent.localName; parent = parent.parentElement) {
            // A landmark or a class says where to look
            if (parent.classList.length || /^(?:header|footer|nav|main|aside)$/.test(parent.localName)) {
                names.unshift(name(parent));
            }
        }

        return names.join(' ');
    };

    /**
     * Returns the article that contains the element, unless it has an ID of its own.
     */
    const findArticle = (element) => parseInt(element.closest('.mod_article')?.id.match(/^article-(\d+)$/)?.[1] ?? '0', 10);

    const isVisible = (page, element) => {
        if (element.checkVisibility && !element.checkVisibility({ opacityProperty: true, visibilityProperty: true })) {
            return false;
        }

        // Texts that are only meant for screen readers
        for (let node = element; node && 'body' !== node.localName; node = node.parentElement) {
            const style = page.getComputedStyle(node);
            const box = node.getBoundingClientRect();

            if ('inline' !== style.display && 'contents' !== style.display && 'visible' !== style.overflow && (box.width <= 1 || box.height <= 1)) {
                return false;
            }

            if ('0' === style.opacity || 'hidden' === style.visibility || ('absolute' === style.position && /^rect\((?:0|1)px/.test(style.clip))) {
                return false;
            }
        }

        const box = element.getBoundingClientRect();

        return box.width > 1 && box.height > 1 && box.right + page.scrollX > 0 && box.bottom + page.scrollY > 0;
    };

    const measureSizes = (page, minimum) => {
        const walker = page.document.createTreeWalker(page.document.body, NodeFilter.SHOW_TEXT);
        const elements = new Set();
        const findings = [];

        while (walker.nextNode()) {
            let element = walker.currentNode.parentElement;

            if (!element || '' === squish(walker.currentNode.data)) {
                continue;
            }

            // Links and emphasised words usually have the size of their paragraph
            while (element.parentElement && 'inline' === page.getComputedStyle(element).display && page.getComputedStyle(element.parentElement).fontSize === page.getComputedStyle(element).fontSize) {
                element = element.parentElement;
            }

            if (elements.has(element)) {
                continue;
            }

            elements.add(element);

            if (element.closest(['script', 'style', 'noscript', 'template', 'sup', 'sub', 'svg', ...IGNORED].join(','))) {
                continue;
            }

            const size = parseFloat(page.getComputedStyle(element).fontSize);

            if (size > 0 && size < minimum && isVisible(page, element)) {
                findings.push({ type: 'size', size: Math.round(size * 10) / 10, element });
            }
        }

        return findings;
    };

    const measureContrast = async (page, axe) => {
        const result = await axe.run(
            { exclude: IGNORED.map((selector) => [selector]) },
            { runOnly: ['color-contrast'], resultTypes: ['violations', 'incomplete'], elementRef: true, iframes: false },
        );

        const nodes = (list) => list.flatMap((rule) => rule.nodes);

        return {
            unclear: nodes(result.incomplete).length,
            findings: nodes(result.violations).map((node) => {
                const data = node.any[0]?.data ?? {};

                return {
                    type: 'contrast',
                    color: data.fgColor,
                    background: data.bgColor,
                    required: parseFloat(data.expectedContrastRatio),
                    element: node.element,
                };
            }).filter((finding) => finding.element && finding.color && finding.background),
        };
    };

    const measurePage = async ({ url }, options) => {
        const frame = await loadFrame(url, options.container);

        try {
            const page = frame.contentWindow;
            await disableAnimations(page);
            const axe = await loadAxe(page, options.axe);
            const result = { unclear: 0, findings: [] };

            for (const [device, width] of Object.entries(WIDTHS)) {
                frame.width = width;
                await showContents(page);

                const contrast = await measureContrast(page, axe);

                // The same texts are unclear on both devices
                result.unclear = Math.max(result.unclear, contrast.unclear);
                result.findings.push(...[...contrast.findings, ...measureSizes(page, options.minimum)].map(({ element, ...finding }) => ({
                    ...finding,
                    device,
                    article: findArticle(element),
                    text: squish(element.textContent).slice(0, 100),
                    selector: describe(element),
                })));
            }

            return result;
        } finally {
            frame.remove();
        }
    };

    const measure = async (section) => {
        const status = section.querySelector('[data-rc-status]');
        const start = section.querySelector('[data-rc-measure]');
        const cancel = section.querySelector('[data-rc-cancel]');
        const container = document.createElement('div');
        const { url, axe, token, minimum, textProgress, textSaving, textError, textNone } = section.dataset;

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
                        if (target.origin !== location.origin) {
                            throw new Error('The page has another address.');
                        }

                        const result = await measurePage(page, { container, axe, minimum: parseInt(minimum, 10) });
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

        if (button) {
            measure(button.closest('[data-rc-design]'));
        }
    });
})();
