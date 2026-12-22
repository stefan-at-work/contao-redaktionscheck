/**
 * Measures colours and font sizes of the page it is part of, see measure.js. It runs in a
 * frame without access to the back end and answers to the messages from there.
 */
(() => {
    const { axe } = window;
    const IGNORED = ['.sf-toolbar', '.sf-minitoolbar', '#contao-preview-toolbar', '.cto-toolbar'];

    const wait = (milliseconds) => new Promise((resolve) => { setTimeout(resolve, milliseconds); });
    const squish = (text) => text.replace(/[\s\u00a0]+/g, ' ').trim();

    const disableAnimations = async () => {
        try {
            // Texts that fade in would have the wrong colour. Unlike a style element,
            // this is not blocked by a content security policy.
            const styles = new CSSStyleSheet();
            styles.replaceSync('*, *::before, *::after { animation: none !important; transition: none !important; }');
            document.adoptedStyleSheets = [...document.adoptedStyleSheets, styles];
        } catch {}

        await Promise.race([document.fonts?.ready, wait(3000)]);
    };

    const showContents = async () => {
        // Some contents only appear while scrolling
        for (let top = 0, i = 0; top < document.documentElement.scrollHeight && i < 30; top += innerHeight, ++i) {
            scrollTo(0, top);
            await wait(40);
        }

        scrollTo(0, 0);
        await wait(300);
    };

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

    const isVisible = (element) => {
        if (element.checkVisibility && !element.checkVisibility({ opacityProperty: true, visibilityProperty: true })) {
            return false;
        }

        // Texts that are only meant for screen readers
        for (let node = element; node && 'body' !== node.localName; node = node.parentElement) {
            const style = getComputedStyle(node);
            const box = node.getBoundingClientRect();

            if ('inline' !== style.display && 'contents' !== style.display && 'visible' !== style.overflow && (box.width <= 1 || box.height <= 1)) {
                return false;
            }

            if ('0' === style.opacity || 'hidden' === style.visibility || ('absolute' === style.position && /^rect\((?:0|1)px/.test(style.clip))) {
                return false;
            }
        }

        const box = element.getBoundingClientRect();

        return box.width > 1 && box.height > 1 && box.right + scrollX > 0 && box.bottom + scrollY > 0;
    };

    const measureSizes = (minimum) => {
        const walker = document.createTreeWalker(document.body, NodeFilter.SHOW_TEXT);
        const elements = new Set();
        const findings = [];

        while (walker.nextNode()) {
            let element = walker.currentNode.parentElement;

            if (!element || '' === squish(walker.currentNode.data)) {
                continue;
            }

            // Links and emphasised words usually have the size of their paragraph
            while (element.parentElement && 'inline' === getComputedStyle(element).display && getComputedStyle(element.parentElement).fontSize === getComputedStyle(element).fontSize) {
                element = element.parentElement;
            }

            if (elements.has(element)) {
                continue;
            }

            elements.add(element);

            if (element.closest(['script', 'style', 'noscript', 'template', 'sup', 'sub', 'svg', ...IGNORED].join(','))) {
                continue;
            }

            const size = parseFloat(getComputedStyle(element).fontSize);

            if (size > 0 && size < minimum && isVisible(element)) {
                findings.push({ type: 'size', size: Math.round(size * 10) / 10, element });
            }
        }

        return findings;
    };

    const measureContrast = async () => {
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

    const measure = async (minimum) => {
        await disableAnimations();
        await showContents();

        const contrast = await measureContrast();

        return {
            unclear: contrast.unclear,
            findings: [...contrast.findings, ...measureSizes(minimum)].map(({ element, ...finding }) => ({
                ...finding,
                article: findArticle(element),
                text: squish(element.textContent).slice(0, 100),
                selector: describe(element),
            })),
        };
    };

    window.addEventListener('message', async (event) => {
        if (window.parent !== event.source || !event.data?.redaktionscheck) {
            return;
        }

        // The scripts of the page do not need to see it
        event.stopImmediatePropagation();

        try {
            event.ports[0].postMessage(await measure(event.data.minimum));
        } catch (error) {
            event.ports[0].postMessage({ error: String(error) });
        }
    });
})();
