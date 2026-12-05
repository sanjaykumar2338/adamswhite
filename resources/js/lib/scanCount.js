export function formatScanCount(t, count) {
    return t(count === 1 ? 'dashboard.scan_count_one' : 'dashboard.scan_count_other', { count });
}
