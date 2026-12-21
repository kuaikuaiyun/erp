(() => {
    'use strict';

    // One multipart file per batch. Keep original row keys even after deleting rows.
    function pack(form, data) {
        const files = [];
        const names = [];
        for (const [name, file] of data) {
            const match = /^(?:ads|entries|advertising)\[(\d+)\]\[screenshot\]$/.exec(name);
            if (!match || !(file instanceof File)) continue;
            names.push(name);
            if (file.name || file.size) files.push([Number(match[1]), file]);
        }
        const marker = form.elements.namedItem('_ad_shots');
        if (files.length <= Number(marker.dataset.fileLimit)) {
            data.set('_ad_shots', String(files.length));
            return;
        }
        const limit = Number(marker.dataset.byteLimit) || Infinity;
        const batches = [];
        let bytes = 0;
        for (const pair of files) {
            if (!batches.length || bytes + pair[1].size > limit) {
                batches.push([]);
                bytes = 0;
            }
            batches[batches.length - 1].push(pair);
            bytes += pair[1].size;
        }
        for (const name of names) data.delete(name);
        batches.forEach((batch, i) => {
            data.append('_ad_batches[' + i + ']', new Blob(batch.map(pair => pair[1])), 'screenshots.bin');
        });
        data.set('_ad_shots', JSON.stringify(batches.map(batch => batch.map(([index, file]) => [index, file.size]))));
    }

    document.querySelectorAll('input[name="_ad_shots"]').forEach(marker => {
        marker.form.addEventListener('formdata', event => {
            if (!marker.form.hasAttribute('data-compress-shots')) pack(marker.form, event.formData);
        });
    });
    window.packAdvertisingScreenshots = pack;
})();
