import ScanActivityChart from "@/Components/ScanActivityChart";
import AuthenticatedLayout from "@/Layouts/AuthenticatedLayout";
import { countryName } from "@/countryNames";
import { formatScanCount } from "@/lib/scanCount";
import { useTranslation } from "@/i18n";
import { Head, Link } from "@inertiajs/react";
import ReactApexChart from "react-apexcharts";
import { useState } from "react";
import { shortWeekday } from '@/lib/localizedDates';

export default function StatisticsIndex({
    days,
    timezone,
    total,
    series,
    weekday,
    hourly,
    devices,
    countries,
    topProducts,
    topStaff,
    topLocations,
    mostActive,
    locations,
    selectedLocation,
    products,
    selectedProduct,
}) {
    const { t, locale } = useTranslation();
    const [selectedWeekday, setSelectedWeekday] = useState(null);
    const [selectedHour, setSelectedHour] = useState(null);
    const weekdayLabels = Array.from({ length: 7 }, (_, day) => shortWeekday(Date.UTC(2026, 10, 15 + day), locale));
    const deviceLabels = devices.map((item) =>
        t(`statistics.device_${item.category}`),
    );
    const deviceTotal = devices.reduce((sum, item) => sum + Number(item.total), 0);
    const leadingDevice = devices.reduce((leader, item) => Number(item.total) > Number(leader?.total ?? -1) ? item : leader, null);
    const leadingDevicePercent = deviceTotal && leadingDevice ? Math.round((Number(leadingDevice.total) / deviceTotal) * 100) : 0;
    const deviceColors = ["#E6C87A", "#0B1120", "#94A3B8", "#CBD5E1"];
    const largestCountryTotal = Math.max(...countries.map((item) => Number(item.total)), 1);
    const baseBar = (categories, hourlyAxis = false, onSelect) => ({
        chart: {
            toolbar: { show: false },
            parentHeightOffset: 0,
            fontFamily: "Inter, sans-serif",
            foreColor: "#64748b",
            events: {
                click: (_event, _chart, options) => {
                    if (Number.isInteger(options?.dataPointIndex) && options.dataPointIndex >= 0) onSelect(options.dataPointIndex);
                },
                dataPointSelection: (_event, _chart, options) => onSelect(options.dataPointIndex),
            },
        },
        colors: ["#E6C87A"],
        plotOptions: { bar: { borderRadius: 4, borderRadiusApplication: "end", columnWidth: hourlyAxis ? "48%" : "55%" } },
        dataLabels: { enabled: false },
        grid: { borderColor: "#e2e8f0", strokeDashArray: 4, padding: { left: 4, right: 8 } },
        xaxis: {
            categories,
            axisBorder: { show: false },
            axisTicks: { show: false },
            labels: {
                rotate: 0,
                hideOverlappingLabels: true,
                style: { fontSize: "11px", fontWeight: 500 },
                formatter: hourlyAxis ? (value) => Number.parseInt(value, 10) % 4 === 0 ? value : "" : undefined,
            },
        },
        yaxis: { min: 0, forceNiceScale: true, decimalsInFloat: 0, tickAmount: 4, labels: { minWidth: 22, formatter: (value) => String(Math.round(value)) } },
        tooltip: {
            shared: false,
            intersect: false,
            theme: "light",
            y: {
                formatter: (value) => formatScanCount(t, value),
            },
        },
        responsive: [{ breakpoint: 640, options: {
            plotOptions: { bar: { columnWidth: hourlyAxis ? "42%" : "48%" } },
            xaxis: { labels: { style: { fontSize: "10px" } } },
            tooltip: { fixed: { enabled: true, position: "topRight", offsetX: -8, offsetY: 8 } },
        } }],
    });
    const deviceOptions = {
        chart: { toolbar: { show: false }, parentHeightOffset: 0, fontFamily: "Inter, sans-serif" },
        labels: deviceLabels,
        colors: deviceColors,
        legend: { show: false },
        dataLabels: { enabled: false },
        stroke: { colors: ["#fff"], width: 3 },
        tooltip: { y: { formatter: (value) => formatScanCount(t, value) } },
        noData: { text: t("statistics.empty") },
        plotOptions: {
            pie: {
                donut: {
                    size: "72%",
                    labels: { show: false },
                },
            },
        },
    };

    return (
        <AuthenticatedLayout
            header={
                <>
                    <p
                        className="text-xs font-bold uppercase tracking-[.2em] text-[#8F6D1E]"
                        translate="no"
                    >
                        SHIFTRIX TRACK
                    </p>
                    <p className="mt-0.5 text-sm font-semibold text-slate-500">
                        {t("statistics.workspace")}
                    </p>
                </>
            }
        >
            <Head title={t("statistics.title")} />
            <div className="mx-auto max-w-[1500px] px-4 py-7 sm:px-6 lg:px-8 xl:px-10">
                <section className="premium-hero rounded-2xl px-6 py-7 text-white shadow-xl shadow-[#0B1120]/10 sm:px-8 lg:flex lg:items-end lg:justify-between">
                    <div>
                        <p className="text-xs font-bold uppercase tracking-[.22em] text-[#E6C87A]">
                            {t("statistics.eyebrow")}
                        </p>
                        <h1 className="mt-2 text-3xl font-black sm:text-4xl">
                            {t("statistics.title")}
                        </h1>
                        <p className="mt-3 max-w-2xl text-sm leading-6 text-slate-300">
                            {t("statistics.intro")}
                        </p>
                    </div>
                    <a
                        href={route("statistics.export", { days, location: selectedLocation || undefined, product: selectedProduct || undefined })}
                        className="mt-5 inline-flex rounded-[10px] bg-[#E6C87A] px-5 py-3 text-sm font-black text-[#0B1120] hover:bg-[#E6C87A] lg:mt-0"
                    >
                        {t("statistics.export")}
                    </a>
                </section>

                <div className="mt-5 flex min-w-0 flex-col gap-3 rounded-2xl border border-slate-200 bg-white p-4 shadow-sm lg:flex-row lg:items-center lg:justify-between lg:gap-5">
                    <div className="grid w-full grid-cols-3 rounded-[10px] bg-slate-100 p-1 lg:w-auto">
                        {[7, 30, 90].map((value) => (
                            <Link
                                key={value}
                                href={route("statistics.index", {
                                    days: value,
                                    location: selectedLocation || undefined,
                                    product: selectedProduct || undefined,
                                })}
                                preserveScroll
                                className={`min-w-0 whitespace-nowrap rounded-lg px-1 py-2.5 text-center text-sm font-black sm:px-4 ${days === value ? "bg-[#0B1120] text-white shadow-sm" : "text-slate-600"}`}
                            >
                                {t("statistics.days", { count: value })}
                            </Link>
                        ))}
                    </div>
                    <div className="grid w-full min-w-0 gap-3 sm:grid-cols-2 lg:w-auto lg:flex-1">
                        <label className="flex min-w-0 flex-col gap-1 text-sm font-bold text-slate-500">
                            <span>{t("statistics.product_filter")}</span>
                            <select value={selectedProduct || ""} onChange={(event) => window.location.assign(route("statistics.index", { days, location: selectedLocation || undefined, product: event.target.value || undefined }))} className="w-full min-w-0 rounded-[10px] border-slate-200 py-2 text-sm text-[#0B1120] focus:border-[#E6C87A] focus:ring-[#E6C87A]">
                                <option value="">{t("statistics.all_products")}</option>
                                {products.map((product) => <option key={product.id} value={product.id}>{product.display_name ? `${product.display_name} (${product.code_id})` : product.code_id}</option>)}
                            </select>
                        </label>
                        <label className="flex min-w-0 flex-col gap-1 text-sm font-bold text-slate-500">
                            <span>{t("locations.filter")}</span>
                            <select value={selectedLocation || ""} onChange={(event) => window.location.assign(route("statistics.index", { days, location: event.target.value || undefined, product: selectedProduct || undefined }))} className="w-full min-w-0 rounded-[10px] border-slate-200 py-2 text-sm text-[#0B1120] focus:border-[#E6C87A] focus:ring-[#E6C87A]">
                                <option value="">{t("locations.all")}</option>
                                {locations.map((location) => <option key={location.id} value={location.id}>{location.name}</option>)}
                            </select>
                        </label>
                    </div>
                    <p className="text-sm font-semibold leading-5 text-slate-500 lg:shrink-0">
                        {t("statistics.timezone")}:{" "}
                        <span className="text-[#0B1120]">{timezone}</span>
                    </p>
                </div>

                <div className="mt-5 grid gap-4 sm:grid-cols-3">
                    <Stat
                        value={total.toLocaleString(locale)}
                        label={t("statistics.real_total")}
                        detail={t("statistics.bots_excluded")}
                    />
                    <Stat
                        value={
                            mostActive.day
                                ? new Intl.DateTimeFormat(locale, {
                                      dateStyle: "medium",
                                      timeZone: "UTC",
                                  }).format(
                                      new Date(
                                          `${mostActive.day.day}T00:00:00Z`,
                                      ),
                                  )
                                : "—"
                        }
                        label={t("statistics.active_day")}
                        detail={
                            mostActive.day
                                ? formatScanCount(t, mostActive.day.total)
                                : t("statistics.unavailable")
                        }
                    />
                    <Stat
                        value={
                            mostActive.hour
                                ? `${String(mostActive.hour.hour).padStart(2, "0")}:00`
                                : "—"
                        }
                        label={t("statistics.active_hour")}
                        detail={
                            mostActive.hour
                                ? formatScanCount(t, mostActive.hour.total)
                                : t("statistics.unavailable")
                        }
                    />
                </div>

                <section className="mt-5 rounded-2xl border border-slate-200 bg-white p-5 shadow-sm sm:p-7">
                    <div>
                        <p className="text-xs font-bold uppercase tracking-[.18em] text-[#8F6D1E]">
                            {t("statistics.trend")}
                        </p>
                        <h2 className="mt-1 text-xl font-black text-[#0B1120]">
                            {t("statistics.daily_scans")}
                        </h2>
                    </div>
                    <ScanActivityChart
                        series={series}
                        locale={locale}
                        t={t}
                        defaultRange={days}
                        showRangeSelector={false}
                    />
                </section>

                <div className="mt-5 grid gap-5 xl:grid-cols-2">
                    <ChartCard
                        title={t("statistics.weekday")}
                        empty={total === 0}
                        t={t}
                    >
                        <ReactApexChart
                            type="bar"
                            height={300}
                            options={baseBar(weekdayLabels, false, setSelectedWeekday)}
                            series={[
                                {
                                    name: t("dashboard.scans"),
                                    data: weekday.map((item) => item.total),
                                },
                            ]}
                        />
                        {selectedWeekday !== null && <p className="mt-1 text-center text-sm font-semibold text-slate-600" role="status">{weekdayLabels[selectedWeekday]}: <span className="text-[#0B1120]">{formatScanCount(t, weekday[selectedWeekday].total)}</span></p>}
                    </ChartCard>
                    <ChartCard
                        title={t("statistics.hour")}
                        empty={total === 0}
                        t={t}
                    >
                        <ReactApexChart
                            type="bar"
                            height={300}
                            options={baseBar(
                                hourly.map(
                                    (item) =>
                                        `${String(item.hour).padStart(2, "0")}h`,
                                ), true, setSelectedHour,
                            )}
                            series={[
                                {
                                    name: t("dashboard.scans"),
                                    data: hourly.map((item) => item.total),
                                },
                            ]}
                        />
                        {selectedHour !== null && <p className="mt-1 text-center text-sm font-semibold text-slate-600" role="status">{String(hourly[selectedHour].hour).padStart(2, "0")}h: <span className="text-[#0B1120]">{formatScanCount(t, hourly[selectedHour].total)}</span></p>}
                    </ChartCard>
                </div>
                <div className="mt-5 grid gap-5 xl:grid-cols-2">
                    <ChartCard
                        title={t("statistics.devices")}
                        empty={deviceTotal === 0}
                        t={t}
                    >
                        <div className="relative mx-auto max-w-[320px]"><ReactApexChart
                            type="donut"
                            height={280}
                            options={deviceOptions}
                            series={devices.map((item) => Number(item.total))}
                        /><div className="pointer-events-none absolute inset-0 flex flex-col items-center justify-center text-center" aria-hidden="true">
                            <span className="text-2xl font-black text-[#0B1120]">{leadingDevicePercent}%</span>
                            <span className="mt-1 max-w-28 text-xs font-semibold text-slate-500">{leadingDevice && t(`statistics.device_${leadingDevice.category}`)}</span>
                        </div></div>
                        <ul className="mt-3 space-y-2" aria-label={t("statistics.devices")}>
                            {devices.filter((item) => Number(item.total) > 0).map((item) => {
                                const index = devices.findIndex((device) => device.category === item.category);
                                const percent = new Intl.NumberFormat(locale, { maximumFractionDigits: 1 }).format(Number(item.total) / deviceTotal * 100);
                                return <li key={item.category} className="flex items-center justify-between gap-3 text-sm">
                                    <span className="flex min-w-0 items-center gap-2 font-semibold text-slate-700"><span className="h-3 w-3 shrink-0 rounded-full" style={{ backgroundColor: deviceColors[index] }} aria-hidden="true" />{t(`statistics.device_${item.category}`)}</span>
                                    <span className="shrink-0 tabular-nums text-slate-600">{percent}% · {Number(item.total).toLocaleString(locale)}</span>
                                </li>;
                            })}
                        </ul>
                    </ChartCard>
                    <section className="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm sm:p-7">
                        <h2 className="text-lg font-black text-[#0B1120]">
                            {t("statistics.countries")}
                        </h2>
                        {countries.length ? (
                            <div className="mt-5 space-y-4">
                                {countries.map((item) => (
                                    <div key={item.country}>
                                        <div className="flex items-center justify-between gap-3 text-sm">
                                            <span className="min-w-0 break-words font-bold text-slate-700">
                                            {countryName(
                                                item.country,
                                                locale,
                                                t("statistics.country_unknown"),
                                            )}
                                            </span>
                                            <span className="shrink-0 tabular-nums font-black text-[#0B1120]">{Number(item.total).toLocaleString(locale)}</span>
                                        </div>
                                        <div className="mt-2 h-2 overflow-hidden rounded-full bg-slate-100" role="img" aria-label={`${countryName(item.country, locale, t("statistics.country_unknown"))}: ${formatScanCount(t, Number(item.total))}`}>
                                            <div className="h-full rounded-full bg-[#E6C87A]" style={{ width: `${Number(item.total) / largestCountryTotal * 100}%` }} />
                                        </div>
                                    </div>
                                ))}
                            </div>
                        ) : (
                            <Empty t={t} />
                        )}
                    </section>
                </div>
                <div className="mt-5 grid gap-5 xl:grid-cols-2">
                    <Ranking
                        title={t("statistics.top_products")}
                        rows={topProducts}
                        locale={locale}
                        empty={t("statistics.empty")}
                        label={(row) => row.display_name || row.code_id}
                    />
                    <Ranking
                        title={t("statistics.top_staff")}
                        rows={topStaff}
                        locale={locale}
                        empty={t("statistics.no_named_products")}
                        label={(row) => row.display_name}
                    />
                    <Ranking
                        title={t("statistics.top_locations")}
                        rows={topLocations}
                        locale={locale}
                        empty={t("statistics.no_locations")}
                        label={(row) => row.name}
                    />
                </div>
                <details className="mt-5 rounded-2xl border border-slate-200 bg-white px-5 py-4 text-xs leading-5 text-slate-600"><summary className="cursor-pointer font-semibold text-[#8F6D1E]">{t("statistics.about_data")}</summary><p className="mt-3">{t("statistics.metadata_note")} <a href="https://ipinfo.io" target="_blank" rel="noreferrer" className="font-semibold underline decoration-[#E6C87A] underline-offset-2 hover:text-[#0B1120]">{t("statistics.ipinfo_attribution")}</a></p></details>
            </div>
        </AuthenticatedLayout>
    );
}

function Stat({ value, label, detail }) {
    return (
        <div className="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
            <p className="text-2xl font-black text-[#0B1120]">{value}</p>
            <p className="mt-1 text-sm font-bold text-slate-700">{label}</p>
            <p className="mt-1 text-xs text-slate-500">{detail}</p>
        </div>
    );
}
function ChartCard({ title, empty, t, children }) {
    return (
        <section className="min-w-0 rounded-2xl border border-slate-200 bg-white p-5 shadow-sm sm:p-7">
            <h2 className="text-lg font-black text-[#0B1120]">{title}</h2>
            {empty ? <Empty t={t} /> : <div className="mt-3">{children}</div>}
        </section>
    );
}
function Empty({ t }) {
    return (
        <div className="mt-5 flex h-52 items-center justify-center rounded-2xl border border-dashed border-slate-200 bg-slate-50 text-sm font-semibold text-slate-500">
            {t("statistics.empty")}
        </div>
    );
}
function Ranking({ title, rows, locale, empty, label }) {
    const maximum = Math.max(...rows.map((row) => Number(row.total)), 1);
    return (
        <section className="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm sm:p-7">
            <h2 className="text-lg font-black text-[#0B1120]">{title}</h2>
            {rows.length ? (
                <div className="mt-5 space-y-4">
                    {rows.map((row, index) => (
                        <div key={row.id}>
                            <div className="flex items-center justify-between gap-4 text-sm">
                                <span className="min-w-0 truncate font-bold text-slate-700">
                                    <span className="mr-2 text-slate-400">
                                        {index + 1}.
                                    </span>
                                    {label(row)}
                                </span>
                                <span className="shrink-0 font-black text-[#0B1120]">
                                    {Number(row.total).toLocaleString(locale)}
                                </span>
                            </div>
                            <div className="mt-2 h-2 overflow-hidden rounded-full bg-slate-100">
                                <div
                                    className="ranking-bar h-full rounded-full bg-[#E6C87A]"
                                    style={{
                                        width: `${Math.max((Number(row.total) / maximum) * 100, 4)}%`,
                                        animationDelay: `${index * 55}ms`,
                                    }}
                                />
                            </div>
                        </div>
                    ))}
                </div>
            ) : (
                <p className="mt-5 rounded-2xl border border-dashed border-slate-200 bg-slate-50 px-5 py-10 text-center text-sm font-semibold text-slate-500">
                    {empty}
                </p>
            )}
        </section>
    );
}
