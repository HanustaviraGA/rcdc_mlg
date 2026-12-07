<script>
(() => {
    const root = document.getElementById('characterBuilding');
    if (!root) return;
    const { uploadPreviewUrl, uploadUrl, csrf } = root.dataset;
    // The page is loaded again on every visit: requests of the previous visit must not touch the new page.
    (window.characterBuildingUploads || []).forEach(state => state.request?.abort());
    const states = [];
    window.characterBuildingUploads = states;
    const PERIOD_FIELDS = ['academic_year', 'semester', 'year', 'quarter'];

    root.querySelectorAll('[data-cb-upload]').forEach(section => {
        const kind = section.dataset.cbUpload;
        const state = { file: null, preview: null, request: null, sequence: 0, loading: false, importing: false, deleting: false, confirmed: false };
        states.push(state);
        const part = name => section.querySelector(`[data-cb-part="${name}"]`);
        const form = section.querySelector('[data-cb-upload-form]');
        const field = name => form.elements[name];
        const file = field('workbook');
        const current = sequence => section.isConnected && window.characterBuildingUploads === states && sequence === state.sequence;
        const message = (name, value) => { part(name).textContent = value; part(name).hidden = !value; };
        const errorText = error => error.errors ? Object.values(error.errors).flat().join('\n') : error.message || 'File gagal diproses. Silakan coba kembali.';
        const mapping = () => Object.fromEntries([...part('mapping-rows').querySelectorAll('select')]
            .map(select => [select.dataset.field, select.value === '' ? null : Number(select.value)]));

        function valid() {
            if (!state.preview) return false;
            // One Excel column may feed several system columns.
            const values = mapping();
            return Object.keys(state.preview.mapping_config.required).every(name => Number.isInteger(values[name]));
        }

        function controls() {
            const busy = state.loading || state.importing || state.deleting;
            [...PERIOD_FIELDS, 'workbook', 'sheet', 'header_row'].forEach(name => {
                if (field(name)) field(name).disabled = state.importing || state.deleting || (state.loading && ['sheet', 'header_row'].includes(name));
            });
            part('mapping-rows').querySelectorAll('select').forEach(select => { select.disabled = busy; });
            section.querySelectorAll('[data-cb-upload-delete]').forEach(button => { button.disabled = busy; });
            part('submit').disabled = busy || !state.confirmed || !valid();
            part('confirm').disabled = busy || state.confirmed || !valid();
            part('retry').disabled = busy;
            part('mapping-status').textContent = !state.preview ? '' : !valid() ? 'Petakan semua kolom wajib.'
                : state.confirmed ? 'Pemetaan dikonfirmasi. Data siap diimpor.' : 'Periksa kolom lalu konfirmasikan pemetaan.';
        }

        function render(preview) {
            field('sheet').replaceChildren(...preview.sheets.map(name => new Option(name, name, false, name === preview.sheet)));
            field('header_row').value = preview.header_row;
            part('sheet-controls').hidden = false;
            const { required, optional } = preview.mapping_config;
            const example = index => String(preview.preview_data.map(row => row[index]).find(value => value !== '' && value !== null && value !== undefined) ?? '—');
            part('mapping-rows').replaceChildren(...Object.entries({ ...required, ...optional }).map(([name, label]) => {
                const row = document.createElement('tr');
                const title = document.createElement('td');
                const cell = document.createElement('td');
                const sample = document.createElement('td');
                title.textContent = label + (Object.hasOwn(required, name) ? ' (wajib)' : ' (opsional)');
                const select = document.createElement('select');
                select.className = 'form-select form-select-sm';
                select.style.minWidth = '190px';
                select.dataset.field = name;
                select.setAttribute('aria-label', 'Pemetaan ' + label);
                select.append(new Option('— Tidak dipetakan —', ''));
                preview.headers.forEach((header, index) => select.append(new Option(`${index + 1}. ${header || 'Kolom tanpa nama'}`, String(index))));
                if (Number.isInteger(preview.suggested_mapping[name])) select.value = String(preview.suggested_mapping[name]);
                const update = () => { sample.textContent = select.value === '' ? '—' : example(Number(select.value)); };
                select.addEventListener('change', () => { state.confirmed = false; update(); controls(); });
                update();
                sample.className = 'text-muted text-break';
                cell.append(select);
                row.append(title, cell, sample);
                return row;
            }));
            const head = document.createElement('tr');
            preview.headers.forEach((label, index) => {
                const cell = document.createElement('th');
                cell.className = 'text-nowrap';
                cell.textContent = label || `Kolom ${index + 1}`;
                head.append(cell);
            });
            part('preview-head').replaceChildren(head);
            part('preview-rows').replaceChildren(...preview.preview_data.map(values => {
                const row = document.createElement('tr');
                preview.headers.forEach((_, index) => {
                    const cell = document.createElement('td');
                    cell.className = 'text-nowrap';
                    cell.textContent = values[index] ?? '';
                    row.append(cell);
                });
                return row;
            }));
            part('mapping').hidden = false;
        }

        async function request(url, data, signal, method = 'POST') {
            const response = await fetch(url, { method, body: data, signal, headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrf } });
            const payload = await response.json().catch(() => { throw { message: 'Respons server tidak dapat dibaca. Silakan coba kembali.' }; });
            if (!response.ok || payload.success !== true) throw payload;
            return payload;
        }

        function changed(period) {
            root.dispatchEvent(new CustomEvent('cb:data-changed', { detail: { tab: kind, period } }));
        }

        async function preview(options = {}) {
            if (state.importing || state.deleting) return;
            const sequence = ++state.sequence;
            state.request?.abort();
            state.file = file.files[0] || null;
            state.preview = null;
            state.confirmed = false;
            state.loading = false;
            part('mapping').hidden = true;
            part('retry').hidden = true;
            message('errors', '');
            message('summary', '');
            part('status').textContent = '';
            controls();
            if (!state.file) return;
            if (!/\.(xlsx|xlsb)$/i.test(state.file.name)) { message('errors', 'Pilih file .xlsx atau .xlsb.'); return; }
            if (state.file.size > 20 * 1024 * 1024) { message('errors', 'Ukuran file maksimal 20 MB.'); return; }
            state.loading = true;
            state.request = new AbortController();
            controls();
            part('status').textContent = 'Membaca file…';
            const data = new FormData();
            data.append('kind', kind);
            data.append('workbook', state.file);
            if (options.sheet) data.append('sheet', options.sheet);
            if (options.header) data.append('header_row', options.header);
            try {
                const result = await request(uploadPreviewUrl, data, state.request.signal);
                if (!current(sequence) || file.files[0] !== state.file) return;
                state.preview = result;
                render(result);
                part('status').textContent = 'Pratinjau tersedia. Pilih sheet dan baris header yang sesuai, lalu periksa pemetaan.';
            } catch (error) {
                if (!current(sequence) || error.name === 'AbortError') return;
                message('errors', errorText(error));
                part('status').textContent = '';
                part('retry').hidden = false;
            } finally {
                if (current(sequence)) {
                    state.loading = false;
                    state.request = null;
                    controls();
                }
            }
        }

        const chosen = () => ({ sheet: field('sheet').value, header: field('header_row').value });
        file.addEventListener('change', () => { part('sheet-controls').hidden = true; preview(); });
        field('sheet').addEventListener('change', () => preview({ sheet: field('sheet').value }));
        field('header_row').addEventListener('input', () => { state.confirmed = false; state.preview = null; controls(); });
        field('header_row').addEventListener('change', () => preview(chosen()));
        part('retry').addEventListener('click', () => preview(part('sheet-controls').hidden ? {} : chosen()));
        part('confirm').addEventListener('click', () => {
            if (!state.loading && !state.importing && !state.deleting && valid()) {
                state.confirmed = true;
                controls();
            }
        });

        form.addEventListener('submit', async event => {
            event.preventDefault();
            if (state.loading || state.importing || state.deleting || !state.confirmed || !valid() || file.files[0] !== state.file) return;
            const sequence = state.sequence;
            const data = new FormData();
            data.append('kind', kind);
            data.append('workbook', state.file);
            PERIOD_FIELDS.forEach(name => { if (field(name)) data.append(name, field(name).value); });
            data.append('sheet', state.preview.sheet);
            data.append('header_row', state.preview.header_row);
            data.append('column_mapping', JSON.stringify(mapping()));
            state.importing = true;
            state.request = new AbortController();
            controls();
            message('errors', '');
            message('summary', '');
            try {
                const result = await request(uploadUrl, data, state.request.signal);
                if (!current(sequence)) return;
                message('summary', result.message + (result.warnings?.length ? '\n' + result.warnings.join('\n') : ''));
                if (typeof result.history_html === 'string') part('history').innerHTML = result.history_html;
                file.value = '';
                state.file = null;
                state.preview = null;
                state.confirmed = false;
                part('mapping').hidden = true;
                part('sheet-controls').hidden = true;
                part('status').textContent = '';
                changed(result.period);
            } catch (error) {
                if (current(sequence) && error.name !== 'AbortError') message('errors', errorText(error));
            } finally {
                if (current(sequence)) {
                    state.importing = false;
                    state.request = null;
                    controls();
                }
            }
        });

        section.addEventListener('click', async event => {
            const button = event.target.closest('[data-cb-upload-delete]');
            if (!button || state.loading || state.importing || state.deleting) return;
            if (!window.confirm(`Hapus upload ${button.dataset.label} beserta seluruh datanya? Data yang dihapus tidak dapat dikembalikan.`)) return;
            const sequence = state.sequence;
            const label = button.textContent;
            state.deleting = true;
            state.request = new AbortController();
            controls();
            button.textContent = 'Menghapus…';
            message('errors', '');
            message('summary', '');
            try {
                const result = await request(button.dataset.url, undefined, state.request.signal, 'DELETE');
                if (!current(sequence)) return;
                if (typeof result.history_html === 'string') part('history').innerHTML = result.history_html;
                message('summary', result.message);
                changed(null);
            } catch (error) {
                if (current(sequence) && error.name !== 'AbortError') message('errors', errorText(error));
            } finally {
                button.textContent = label;
                if (current(sequence)) {
                    state.deleting = false;
                    state.request = null;
                    controls();
                }
            }
        });

        controls();
    });
})();
</script>
