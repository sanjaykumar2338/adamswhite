import assert from 'node:assert/strict';
import test from 'node:test';

import { formatScanCount } from '../../resources/js/lib/scanCount.js';

const translations = {
    en: { 'dashboard.scan_count_one': ':count scan', 'dashboard.scan_count_other': ':count scans' },
    fr: { 'dashboard.scan_count_one': ':count scan', 'dashboard.scan_count_other': ':count scans' },
};

for (const locale of ['en', 'fr']) {
    test(`${locale} scan counts use singular only for one`, () => {
        const t = (key, { count }) => translations[locale][key].replace(':count', count);
        assert.equal(formatScanCount(t, 0), '0 scans');
        assert.equal(formatScanCount(t, 1), '1 scan');
        assert.equal(formatScanCount(t, 2), '2 scans');
    });
}
