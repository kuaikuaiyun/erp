// Preview workbooks. Store every value as inline text, including formula-like names.
window.StorePreviewWorkbook = (() => {
    'use strict';
    const enc = new TextEncoder();
    const main = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';
    const rel = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';
    const escape = value => String(value ?? '').replace(/[\x00-\x08\x0B\x0C\x0E-\x1F]/g, '')
        .replaceAll('&', '&amp;').replaceAll('<', '&lt;').replaceAll('>', '&gt;');

    // ZIP stored entries. The preview is limited to a small in-memory sample.
    function zip(files) {
        const parts = [], directory = [];
        let offset = 0;
        function record(size, words, shorts) {
            const view = new DataView(new ArrayBuffer(size));
            for (const [pos, val] of Object.entries(words)) view.setUint32(+pos, val, true);
            for (const [pos, val] of Object.entries(shorts)) view.setUint16(+pos, val, true);
            return view.buffer;
        }
        for (const [name, xml] of Object.entries(files)) {
            const path = enc.encode(name), bytes = enc.encode(xml);
            let crc = -1;
            for (const byte of bytes) {
                crc ^= byte;
                for (let i = 0; i < 8; i++) crc = (crc >>> 1) ^ ((crc & 1) ? 0xedb88320 : 0);
            }
            const n = bytes.length;
            parts.push(record(30, {0: 0x04034b50, 14: ~crc, 18: n, 22: n}, {4: 20, 12: 33, 26: path.length}), path, bytes);
            directory.push(record(46, {0: 0x02014b50, 16: ~crc, 20: n, 24: n, 42: offset},
                {4: 20, 6: 20, 14: 33, 28: path.length}), path);
            offset += 30 + path.length + n;
        }
        const count = directory.length / 2;
        const end = record(22, {0: 0x06054b50, 12: directory.reduce((n, item) => n + item.byteLength, 0), 16: offset},
            {8: count, 10: count});
        return new Blob([...parts, ...directory, end], {type: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'});
    }

    function workbook(headers, data, lists = {}, dates = {}) {
        const rows = [headers, ...data];
        const col = index => {
            let name = '';
            for (let n=index+1;n>0;n=Math.floor((n-1)/26)) name = String.fromCharCode(65+(n-1)%26)+name;
            return name;
        };
        const choices = Object.entries(lists).filter(([,values])=>values.length);
        const extra = choices.length > 0;
        const defined = choices.map(([key,values],i)=>
            '<definedName name="Options_'+key+'">Options!$'+col(i)+'$1:$'+col(i)+'$'+values.length+'</definedName>').join('');
        const validation = choices.map(([key])=>'<dataValidation type="list" allowBlank="1" sqref="'+
            col(+key)+'2:'+col(+key)+'2001"><formula1>Options_'+key+'</formula1></dataValidation>').join('');
        const options = Array.from({length:Math.max(0,...choices.map(([,v])=>v.length))},(_,r)=>
            '<row r="'+(r+1)+'">'+choices.map(([,values],c)=>r>=values.length ? '' :
                '<c r="'+col(c)+(r+1)+'" t="inlineStr"><is><t>'+escape(values[r])+'</t></is></c>').join('')+'</row>').join('');
        const dateRules = Object.entries(dates).map(([key,index])=>
            '<dataValidation type="date" operator="between" allowBlank="'+(key === 'plan_expires_at' ? 1 : 0)+
            '" showErrorMessage="1" sqref="'+col(index)+'2:'+col(index)+'2001">'+
            '<formula1>DATE(2000,1,1)</formula1><formula2>DATE(2100,12,31)</formula2></dataValidation>').join('');
        const widths = headers.map((_, i) => {
            const width = Math.max(...rows.map(row => String(row[i] ?? '').replace(/[^\x00-\x7f]/g, 'xx').length));
            return '<col min="' + (i+1) + '" max="' + (i+1) + '" '+(Object.values(dates).includes(i) ? 'style="2" ' : '')+'width="' + Math.min(55, Math.max(14, width+5)) + '" customWidth="1"/>';
        });
        const body = rows.map((row, r) => '<row r="' + (r+1) + '">' + row.map((v, c) =>
            '<c r="' + col(c) + (r+1) + '" s="' + (r ? 0 : 1) + '" t="inlineStr"><is><t xml:space="preserve">' +
            escape(v) + '</t></is></c>').join('') + '</row>').join('');
        const relationships = items => '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">' +
            items.map(([type, target], i) => '<Relationship Id="rId' + (i+1) + '" Type="' + rel + '/' + type + '" Target="' + target + '"/>').join('') +
            '</Relationships>';
        return zip({
            '[Content_Types].xml': '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">' +
                '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>' +
                '<Default Extension="xml" ContentType="application/xml"/>' +
                [['workbook','sheet'],['styles','styles'],['worksheets/sheet1','worksheet'],...(extra ? [['worksheets/sheet2','worksheet']] : [])].map(([file, type]) =>
                    '<Override PartName="/xl/' + file + '.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.' + type + '.main+xml"/>').join('') + '</Types>',
            '_rels/.rels': relationships([['officeDocument','xl/workbook.xml']]),
            'xl/workbook.xml': '<workbook xmlns="' + main + '" xmlns:r="' + rel + '"><sheets><sheet name="Sheet1" sheetId="1" r:id="rId1"/>' +
                (extra ? '<sheet name="Options" state="hidden" sheetId="2" r:id="rId3"/></sheets><definedNames>'+defined+'</definedNames>' : '</sheets>')+'</workbook>',
            'xl/_rels/workbook.xml.rels': relationships([['worksheet','worksheets/sheet1.xml'],['styles','styles.xml'],...(extra ? [['worksheet','worksheets/sheet2.xml']] : [])]),
            ...(extra ? {'xl/worksheets/sheet2.xml':'<worksheet xmlns="'+main+'"><sheetData>'+options+'</sheetData></worksheet>'} : {}),
            'xl/styles.xml': '<styleSheet xmlns="' + main + '">' +
                '<numFmts count="1"><numFmt numFmtId="164" formatCode="yyyy-mm-dd"/></numFmts>' +
                '<fonts count="2"><font><sz val="11"/></font><font><b/><sz val="11"/></font></fonts>' +
                '<fills count="3"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill>' +
                '<fill><patternFill patternType="solid"><fgColor rgb="FFDCEEFF"/><bgColor indexed="64"/></patternFill></fill></fills>' +
                '<borders count="1"><border/></borders><cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>' +
                '<cellXfs count="3"><xf numFmtId="49" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/>' +
                '<xf numFmtId="49" fontId="1" fillId="2" borderId="0" xfId="0" applyFont="1" applyFill="1"/>' +
                '<xf numFmtId="164" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/></cellXfs>' +
                '<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles></styleSheet>',
            'xl/worksheets/sheet1.xml': '<worksheet xmlns="' + main + '"><sheetViews><sheetView workbookViewId="0">' +
                '<pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews>' +
                '<cols>' + widths.join('') + '</cols><sheetData>' + body + '</sheetData><autoFilter ref="A1:' + col(headers.length-1) + rows.length + '"/>' +
                (extra ? '<dataValidations count="'+(choices.length+Object.keys(dates).length)+'">'+validation+dateRules+'</dataValidations>' : '')+'</worksheet>',
        });
    }

    function download(name, headers, rows, lists, dates) {
        const link = document.createElement('a');
        const stamp = new Date(Date.now() + 28800000).toISOString().slice(0,19).replace(/[-:]/g,'').replace('T','_');
        link.download = name + '_' + stamp + '.xlsx';
        link.href = URL.createObjectURL(workbook(headers, rows, lists, dates));
        link.click();
        setTimeout(() => URL.revokeObjectURL(link.href), 1000);
    }
    return {workbook, download};
})();
