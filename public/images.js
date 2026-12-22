/**
 * Searches the images for text. Everything runs in the browser, no image leaves the website.
 */
(() => {
    if (window.redaktionscheckImages) {
        return;
    }

    window.redaktionscheckImages = true;

    const MAX_SIZE = 1600;
    const MIN_CONFIDENCE = 80;
    const BATCH_SIZE = 10;

    const loadLibrary = (url) => window.Tesseract ? Promise.resolve() : new Promise((resolve, reject) => {
        const script = document.createElement('script');

        script.src = url;
        script.addEventListener('load', resolve);
        script.addEventListener('error', () => reject(new Error('The text recognition cannot be loaded.')));
        document.head.append(script);
    });

    const createWorker = async (url) => {
        await loadLibrary(url);

        const path = new URL('.', new URL(url, location.href)).href;

        // Without these paths the library would load its files from a public server
        const worker = await window.Tesseract.createWorker('deu', window.Tesseract.OEM.LSTM_ONLY, {
            workerPath: `${path}worker.min.js`,
            corePath: `${path}tesseract-core-simd-lstm.js`,
            langPath: path,
            workerBlobURL: false,
            cacheMethod: 'none',
            // Without this the library throws errors that cannot be caught
            errorHandler: (error) => console.warn('Redaktionscheck:', error),
        });

        await worker.setParameters({ tessedit_pageseg_mode: window.Tesseract.PSM.SPARSE_TEXT });

        return worker;
    };

    const draw = (image) => {
        // Small letters are recognised better if they are enlarged
        const scale = Math.min(MAX_SIZE / Math.max(image.width, image.height), image.width < 800 ? 2 : 1);
        const canvas = document.createElement('canvas');
        canvas.width = Math.max(1, Math.round(image.width * scale));
        canvas.height = Math.max(1, Math.round(image.height * scale));

        const context = canvas.getContext('2d', { willReadFrequently: true });
        context.fillStyle = '#fff';
        context.fillRect(0, 0, canvas.width, canvas.height);
        context.drawImage(image, 0, 0, canvas.width, canvas.height);

        return canvas;
    };

    /**
     * Turns white letters on a photo into black letters on white.
     */
    const isolateWhite = (canvas) => {
        const context = canvas.getContext('2d');
        const image = context.getImageData(0, 0, canvas.width, canvas.height);
        const { data } = image;
        let white = 0;

        for (let i = 0; i < data.length; i += 4) {
            const isWhite = Math.min(data[i], data[i + 1], data[i + 2]) > 235;
            white += isWhite;
            data[i] = data[i + 1] = data[i + 2] = isWhite ? 0 : 255;
        }

        const share = white / (data.length / 4);

        // Otherwise there is no text or the background is white
        if (share < 0.002 || share > 0.4) {
            return false;
        }

        context.putImageData(image, 0, 0);

        return true;
    };

    const recognize = async (worker, canvas) => {
        const { data } = await worker.recognize(canvas, {}, { text: false, blocks: true });

        return (data.blocks ?? [])
            .flatMap((block) => block.paragraphs)
            .flatMap((paragraph) => paragraph.lines)
            .flatMap((line) => line.words)
            .filter((word) => word.confidence >= MIN_CONFIDENCE && /[\p{L}\p{N}]{2}/u.test(word.text))
            .map((word) => word.text);
    };

    const readText = async (worker, url) => {
        const response = await fetch(url);

        if (!response.ok) {
            throw new Error(response.statusText);
        }

        const image = await createImageBitmap(await response.blob());

        // Icons
        if (image.width < 80 || image.height < 20) {
            return '';
        }

        const canvas = draw(image);
        image.close();

        const words = await recognize(worker, canvas);

        if (words.length < 3 && isolateWhite(canvas)) {
            const others = await recognize(worker, canvas);

            return (others.length > words.length ? others : words).join(' ');
        }

        return words.join(' ');
    };

    const search = async (section) => {
        const status = section.querySelector('[data-rc-status]');
        const start = section.querySelector('[data-rc-start]');
        const cancel = section.querySelector('[data-rc-cancel]');
        const { url, ocr, token, textProgress, textSaving, textError } = section.dataset;

        let texts = new Map();
        let cancelled = false;
        let worker;

        const stop = () => { cancelled = true; };

        const save = async (finished) => {
            const body = new FormData();
            body.set('REQUEST_TOKEN', token);
            texts.forEach((text, hash) => body.set(`texts[${hash}]`, text));

            if (finished) {
                body.set('finished', '1');
            }

            const response = await fetch(url, { method: 'POST', body });

            if (!response.ok) {
                throw new Error(response.statusText);
            }

            texts = new Map();
        };

        section.removeAttribute('data-autostart');
        start.disabled = true;
        cancel.hidden = false;
        cancel.addEventListener('click', stop);

        try {
            const response = await fetch(url, { headers: { Accept: 'application/json' } });

            if (!response.ok) {
                throw new Error(response.statusText);
            }

            const images = await response.json();
            const progress = (done) => { status.textContent = textProgress.replace('%done%', done).replace('%total%', images.length); };

            progress(0);
            worker = await createWorker(ocr);

            for (const [index, image] of images.entries()) {
                // The section is gone if somebody opens another page of the back end
                if (cancelled || !section.isConnected) {
                    break;
                }

                try {
                    texts.set(image.hash, await readText(worker, image.url));
                } catch (error) {
                    // Do not try a broken image again and again
                    console.warn(`Redaktionscheck: ${image.url}`, error);
                    texts.set(image.hash, '');
                }

                progress(index + 1);

                if (texts.size >= BATCH_SIZE) {
                    await save(false);
                }
            }

            status.textContent = textSaving;
            await save(true);

            if (section.isConnected) {
                location.reload();
            }
        } catch (error) {
            console.error(error);
            status.textContent = textError;
        } finally {
            worker?.terminate();
            cancel.removeEventListener('click', stop);
            cancel.hidden = true;
            start.disabled = false;
        }
    };

    const autostart = () => {
        const section = document.querySelector('[data-rc-images][data-autostart]');

        if (section) {
            search(section);
        }
    };

    document.addEventListener('click', (event) => {
        const button = event.target.closest?.('[data-rc-start]');

        if (button) {
            search(button.closest('[data-rc-images]'));
        }
    });

    // The back end replaces the page without loading it again
    document.addEventListener('turbo:load', autostart);
    autostart();
})();
