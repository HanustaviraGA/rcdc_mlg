import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';
import vm from 'node:vm';

const source = readFileSync(new URL('../../Modules/CharacterBuilding/resources/views/upload_javascript.blade.php', import.meta.url), 'utf8')
    .replace(/<\/?script[^>]*>/g, '');

// A small DOM: nodes keep their children so the mapping selects can be found again.
class Node {
    constructor(tag = 'DIV', props = {}) {
        Object.assign(this, { tagName: tag, dataset: {}, listeners: {}, children: [], attributes: {}, style: {}, hidden: false,
            disabled: false, isConnected: true, textContent: '', innerHTML: '', className: '', _value: '' }, props);
    }
    get value() { return this._value; }
    set value(value) { this._value = String(value); }
    append(...nodes) { this.children.push(...nodes); }
    replaceChildren(...nodes) {
        this.children = nodes;
        if (this.tagName === 'SELECT') this._value = (nodes.find(option => option.selected) ?? nodes[0])?.value ?? '';
    }
    setAttribute(key, value) { this.attributes[key] = value; }
    addEventListener(name, handler) { (this.listeners[name] ??= []).push(handler); }
    async fire(name, event = {}) {
        for (const handler of this.listeners[name] || []) await handler({ preventDefault() {}, target: this, ...event });
    }
    querySelectorAll(selector) {
        const found = [];
        const walk = node => node.children.forEach(child => {
            if (selector === 'select' && child.tagName === 'SELECT') found.push(child);
            if (child instanceof Node) walk(child);
        });
        walk(this);
        return found;
    }
    closest(selector) { return selector === '[data-cb-upload-delete]' && 'cbUploadDelete' in this.dataset ? this : null; }
}

class Option {
    constructor(text, value, defaultSelected = false, selected = false) { Object.assign(this, { text, value, selected }); }
}

const PARTS = ['status', 'retry', 'sheet-controls', 'mapping', 'mapping-rows', 'preview-head', 'preview-rows', 'mapping-status', 'confirm', 'submit',
    'errors', 'summary', 'history'];

function harness({ confirm = true } = {}) {
    const requests = [];
    const events = [];
    const confirmations = [];
    const root = new Node('DIV', { dataset: { uploadPreviewUrl: '/preview', uploadUrl: '/upload', csrf: 'token' } });
    root.dispatchEvent = event => events.push(event);
    const sections = {};
    for (const [kind, period] of [['pengajaran', { academic_year: '2025/2026', semester: 'Ganjil' }], ['pengembangan_diri', { year: '2026', quarter: '3' }]]) {
        const section = new Node('SECTION', { dataset: { cbUpload: kind } });
        const parts = Object.fromEntries(PARTS.map(name => [name, new Node(name === 'confirm' || name === 'retry' || name === 'submit' ? 'BUTTON' : 'DIV',
            { hidden: ['retry', 'sheet-controls', 'mapping', 'errors', 'summary'].includes(name) })]));
        const elements = { workbook: new Node('INPUT', { files: [] }), sheet: new Node('SELECT'), header_row: new Node('INPUT') };
        Object.entries(period).forEach(([name, value]) => { elements[name] = new Node('SELECT', { _value: value }); });
        const form = new Node('FORM', { elements });
        const deletes = [];
        section.querySelector = selector => selector === '[data-cb-upload-form]' ? form : parts[selector.match(/data-cb-part="([^"]+)"/)[1]];
        section.querySelectorAll = selector => (selector === '[data-cb-upload-delete]' ? deletes : []);
        sections[kind] = { section, parts, form, elements, deletes };
    }
    root.querySelectorAll = selector => (selector === '[data-cb-upload]' ? Object.values(sections).map(entry => entry.section) : []);
    const window = { confirm(message) { confirmations.push(message); return confirm; } };
    vm.runInNewContext(source, {
        window, AbortController, Option,
        document: { getElementById: id => (id === 'characterBuilding' ? root : null), createElement: tag => new Node(tag.toUpperCase()) },
        CustomEvent: class { constructor(type, init) { this.type = type; this.detail = init?.detail; } },
        FormData: class {
            values = new Map();
            append(key, value) { this.values.set(key, value); }
        },
        fetch: (url, options) => new Promise(resolve => requests.push({
            url, method: options.method, fields: options.body ? Object.fromEntries(options.body.values) : null,
            respond(data, ok = true) { resolve({ ok, json: async () => data }); },
        })),
    });
    const flush = async () => { for (let i = 0; i < 10; i++) await Promise.resolve(); };
    return { root, sections, requests, events, confirmations, flush, window };
}

const PREVIEW = {
    success: true, kind: 'pengajaran', sheet: 'TLE - Per Dosen', sheets: ['TLE - Per Dosen', 'Lainnya'], header_row: 3,
    headers: ['Periode', 'Kode Dosen', 'Nama Dosen', 'Score TLE'],
    preview_data: [['2025', 'D7051', 'Romanus Piter', '5'], ['2025', 'D6701', 'Gedong', '4']],
    mapping_config: { required: { kode_dosen: 'Kode Dosen', nama_dosen: 'Nama Dosen', score_tle: 'Score TLE' }, optional: { periode: 'Periode', cm: 'CM' } },
    suggested_mapping: { periode: 0, kode_dosen: 1, nama_dosen: 2, score_tle: 3 },
};

async function choose(h, kind = 'pengajaran', name = 'tle.xlsx') {
    const { elements } = h.sections[kind];
    const file = { name, size: 1000 };
    elements.workbook.files = [file];
    void elements.workbook.fire('change');
    await h.flush();
    return file;
}

// Objects made inside the vm context have other prototypes.
const plain = value => JSON.parse(JSON.stringify(value));
const selects = entry => entry.parts['mapping-rows'].querySelectorAll('select');

test('a chosen file is previewed, its mapping confirmed and imported into the chosen semester', async () => {
    const h = harness();
    const tle = h.sections.pengajaran;
    const file = await choose(h);
    assert.equal(h.requests[0].url, '/preview');
    assert.deepEqual(h.requests[0].fields, { kind: 'pengajaran', workbook: file });
    assert.equal(tle.parts.status.textContent, 'Membaca file…');
    assert.equal(tle.elements.sheet.disabled, true);
    h.requests[0].respond(PREVIEW);
    await h.flush();

    assert.equal(tle.parts.mapping.hidden, false);
    assert.equal(tle.parts['sheet-controls'].hidden, false);
    assert.equal(tle.elements.sheet.value, 'TLE - Per Dosen');
    assert.equal(tle.elements.header_row.value, '3');
    // Required fields first, each with the suggested column and an example value.
    const rows = tle.parts['mapping-rows'].children;
    assert.deepEqual(rows.map(row => row.children[0].textContent),
        ['Kode Dosen (wajib)', 'Nama Dosen (wajib)', 'Score TLE (wajib)', 'Periode (opsional)', 'CM (opsional)']);
    assert.deepEqual(selects(tle).map(select => select.value), ['1', '2', '3', '0', '']);
    assert.deepEqual(rows.map(row => row.children[2].textContent), ['D7051', 'Romanus Piter', '5', '2025', '—']);
    assert.equal(tle.parts['preview-rows'].children.length, 2);
    assert.equal(tle.parts['mapping-status'].textContent, 'Periksa kolom lalu konfirmasikan pemetaan.');
    assert.equal(tle.parts.confirm.disabled, false);
    assert.equal(tle.parts.submit.disabled, true, 'the mapping must be confirmed first');

    await tle.parts.confirm.fire('click');
    assert.equal(tle.parts.submit.disabled, false);
    tle.elements.semester.value = 'Genap';
    const importing = tle.form.fire('submit');
    assert.equal(tle.parts.submit.disabled, true);
    assert.equal(tle.elements.workbook.disabled, true);
    const upload = h.requests[1];
    assert.equal(upload.url, '/upload');
    assert.deepEqual({ ...upload.fields, column_mapping: JSON.parse(upload.fields.column_mapping) }, {
        kind: 'pengajaran', workbook: file, academic_year: '2025/2026', semester: 'Genap', sheet: 'TLE - Per Dosen', header_row: 3,
        column_mapping: { kode_dosen: 1, nama_dosen: 2, score_tle: 3, periode: 0, cm: null },
    });
    upload.respond({ success: true, message: 'Import Pengajaran 2025/2026 Genap selesai.', warnings: ['Kolom Periode berisi 2024.'],
        history_html: '<table>riwayat</table>', period: { academic_year: '2025/2026', semester: 'Genap' } });
    await importing;

    assert.equal(tle.parts.summary.textContent, 'Import Pengajaran 2025/2026 Genap selesai.\nKolom Periode berisi 2024.');
    assert.equal(tle.parts.summary.hidden, false);
    assert.equal(tle.parts.history.innerHTML, '<table>riwayat</table>');
    assert.equal(tle.elements.workbook.value, '');
    assert.equal(tle.parts.mapping.hidden, true);
    assert.equal(tle.parts.submit.disabled, true);
    // The tab shows the uploaded semester.
    assert.deepEqual(plain(h.events.map(event => [event.type, event.detail])),
        [['cb:data-changed', { tab: 'pengajaran', period: { academic_year: '2025/2026', semester: 'Genap' } }]]);
});

test('changing the mapping, sheet or header row asks for confirmation again', async () => {
    const h = harness();
    const tle = h.sections.pengajaran;
    await choose(h);
    h.requests[0].respond(PREVIEW);
    await h.flush();
    await tle.parts.confirm.fire('click');

    // A required field without a column cannot be confirmed.
    const [code] = selects(tle);
    code.value = '';
    await code.fire('change');
    assert.equal(tle.parts['mapping-status'].textContent, 'Petakan semua kolom wajib.');
    assert.equal(tle.parts.confirm.disabled, true);
    assert.equal(tle.parts.submit.disabled, true);
    // One column may feed several fields.
    code.value = '2';
    await code.fire('change');
    assert.equal(tle.parts.confirm.disabled, false);

    tle.elements.header_row.value = '4';
    await tle.elements.header_row.fire('input');
    assert.equal(tle.parts.confirm.disabled, true);
    void tle.elements.header_row.fire('change');
    await h.flush();
    assert.deepEqual(h.requests[1].fields, { kind: 'pengajaran', workbook: tle.elements.workbook.files[0], sheet: 'TLE - Per Dosen', header_row: '4' });
    assert.equal(tle.parts.mapping.hidden, true);

    tle.elements.sheet.value = 'Lainnya';
    void tle.elements.sheet.fire('change');
    await h.flush();
    assert.deepEqual(h.requests[2].fields, { kind: 'pengajaran', workbook: tle.elements.workbook.files[0], sheet: 'Lainnya' });
    // The older preview answers late and is ignored.
    h.requests[1].respond({ ...PREVIEW, header_row: 4 });
    h.requests[2].respond({ ...PREVIEW, sheet: 'Lainnya', header_row: 1 });
    await h.flush();
    assert.equal(tle.elements.header_row.value, '1');
    assert.equal(tle.parts.submit.disabled, true);
});

test('a file that cannot be read shows why and can be read again', async () => {
    const h = harness();
    const tle = h.sections.pengajaran;
    await choose(h, 'pengajaran', 'tle.csv');
    assert.equal(h.requests.length, 0);
    assert.equal(tle.parts.errors.textContent, 'Pilih file .xlsx atau .xlsb.');
    assert.equal(tle.parts.errors.hidden, false);

    await choose(h);
    assert.equal(tle.parts.errors.hidden, true);
    h.requests[0].respond({ message: 'The given data was invalid.', errors: { workbook: ['File Excel tidak dapat dibaca.'] } }, false);
    await h.flush();
    assert.equal(tle.parts.errors.textContent, 'File Excel tidak dapat dibaca.');
    assert.equal(tle.parts.retry.hidden, false);
    void tle.parts.retry.fire('click');
    await h.flush();
    assert.deepEqual(h.requests[1].fields, { kind: 'pengajaran', workbook: tle.elements.workbook.files[0] });
});

test('a rejected import keeps the confirmed mapping for another try', async () => {
    const h = harness();
    const selfDevelopment = h.sections.pengembangan_diri;
    await choose(h, 'pengembangan_diri', 'PD Q3.xlsx');
    h.requests[0].respond({ ...PREVIEW, kind: 'pengembangan_diri', sheet: 'Sheet1', sheets: ['Sheet1'], header_row: 5 });
    await h.flush();
    await selfDevelopment.parts.confirm.fire('click');
    const importing = selfDevelopment.form.fire('submit');
    assert.equal(h.requests[1].fields.year, '2026');
    assert.equal(h.requests[1].fields.quarter, '3');
    assert.equal('academic_year' in h.requests[1].fields, false);
    h.requests[1].respond({ message: 'The given data was invalid.', errors: { workbook: ['Baris 6: Score kosong. Baris dilewati.', 'Data sebelumnya tetap tersimpan.'] } }, false);
    await importing;
    assert.equal(selfDevelopment.parts.errors.textContent, 'Baris 6: Score kosong. Baris dilewati.\nData sebelumnya tetap tersimpan.');
    assert.equal(selfDevelopment.parts.submit.disabled, false);
    assert.equal(h.events.length, 0);
    // The other tab's upload is untouched.
    assert.equal(h.sections.pengajaran.parts.mapping.hidden, true);
});

test('deleting an upload asks first, then replaces the history and reloads the tab', async () => {
    const declined = harness({ confirm: false });
    const button = new Node('BUTTON', { dataset: { cbUploadDelete: '', url: '/uploads/pengajaran/4', label: '2025/2026 Ganjil' }, textContent: 'Hapus' });
    declined.sections.pengajaran.deletes.push(button);
    await declined.sections.pengajaran.section.fire('click', { target: button });
    assert.equal(declined.requests.length, 0);
    assert.match(declined.confirmations[0], /Hapus upload 2025\/2026 Ganjil/);

    const h = harness();
    const tle = h.sections.pengajaran;
    tle.deletes.push(button);
    const deleting = tle.section.fire('click', { target: button });
    assert.equal(button.textContent, 'Menghapus…');
    assert.equal(button.disabled, true);
    assert.deepEqual([h.requests[0].url, h.requests[0].method, h.requests[0].fields], ['/uploads/pengajaran/4', 'DELETE', null]);
    h.requests[0].respond({ success: true, message: 'Upload Pengajaran 2025/2026 Ganjil dihapus.', history_html: 'Belum ada upload.',
        period: { academic_year: '2025/2026', semester: 'Ganjil' } });
    await deleting;
    assert.equal(tle.parts.history.innerHTML, 'Belum ada upload.');
    assert.equal(tle.parts.summary.textContent, 'Upload Pengajaran 2025/2026 Ganjil dihapus.');
    assert.equal(button.textContent, 'Hapus');
    assert.deepEqual(plain(h.events.map(event => event.detail)), [{ tab: 'pengajaran', period: null }]);
});
