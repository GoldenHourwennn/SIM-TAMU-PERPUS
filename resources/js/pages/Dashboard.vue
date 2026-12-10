<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { Chart, registerables } from 'chart.js';
import { computed, nextTick, onMounted, onUnmounted, ref } from 'vue';
import PendingInvitationsModal from '@/components/PendingInvitationsModal.vue';
import { dashboard } from '@/routes';
import type { DashboardInvitation, Team } from '@/types';

Chart.register(...registerables);

interface Room {
    id: number;
    room_code: string;
    room_name: string;
    slug: string;
    is_active: boolean;
}

interface GuestLogItem {
    id: number;
    log_code: string;
    room_slug: string;
    room_name: string;
    visitor_name: string;
    member_number: string | null;
    phone_number: string | null;
    category: 'Pelajar' | 'Mahasiswa' | 'ASN/Pegawai' | 'Umum';
    institution_or_district: string;
    purpose: string;
    check_in: string;
    check_in_full: string;
    check_out: string | null;
    entry_method: 'qr_scan' | 'manual_admin' | 'google_form';
    is_active: boolean;
}

const props = defineProps<{
    pendingInvitations?: DashboardInvitation[];
    rooms?: Room[];
    guestLogs?: GuestLogItem[];
    kpi?: {
        total: number;
        total_all_time?: number;
        referensi: number;
        referensi_all?: number;
        tik: number;
        tik_all?: number;
        active: number;
        ref_percentage?: number;
        tik_percentage?: number;
        qr_count?: number;
        manual_count?: number;
        qr_ratio?: number;
        peak_hour?: string;
        avg_duration?: string;
    };
    hourlyLabels?: string[];
    hourlyRef?: number[];
    hourlyTik?: number[];
    categoryStats?: Record<string, number>;
    topPurposes?: Array<{ name: string; count: number; percentage: number }>;
    topInstitutions?: Array<{
        name: string;
        count: number;
        percentage: number;
    }>;
}>();

defineOptions({
    layout: (props: { currentTeam?: Team | null }) => ({
        breadcrumbs: [
            {
                title: 'Dashboard Analitik Kunjungan',
                href: props.currentTeam
                    ? dashboard(props.currentTeam.slug)
                    : '/',
            },
        ],
    }),
});

// Chart refs
const hourlyChartCanvas = ref<HTMLCanvasElement | null>(null);
const categoryChartCanvas = ref<HTMLCanvasElement | null>(null);
let hourlyChartInst: Chart | null = null;
let categoryChartInst: Chart | null = null;

// Filter table
const searchQuery = ref('');
const filterRoom = ref('all');
const filterStatus = ref<'all' | 'active' | 'completed'>('all');

const activeVisitorsCount = computed(() => {
    return (props.guestLogs || []).filter((l) => l.is_active).length;
});

const filteredGuestLogs = computed(() => {
    return (props.guestLogs || []).filter((log) => {
        const matchRoom =
            filterRoom.value === 'all' || log.room_slug === filterRoom.value;
        const matchStatus =
            filterStatus.value === 'all' ||
            (filterStatus.value === 'active' && log.is_active) ||
            (filterStatus.value === 'completed' && !log.is_active);
        const q = searchQuery.value.toLowerCase().trim();
        const matchQuery =
            !q ||
            log.visitor_name.toLowerCase().includes(q) ||
            log.institution_or_district.toLowerCase().includes(q) ||
            (log.purpose && log.purpose.toLowerCase().includes(q)) ||
            (log.member_number && log.member_number.toLowerCase().includes(q));
        return matchRoom && matchStatus && matchQuery;
    });
});

function handleCheckout(logId: number) {
    router.post(
        `/guest-logs/${logId}/checkout`,
        {},
        {
            preserveScroll: true,
        },
    );
}

function handleCheckoutAll() {
    const activeLogs = (props.guestLogs || []).filter((l) => l.is_active);
    if (activeLogs.length === 0) return;

    if (
        confirm(
            `Yakin ingin melakukan check-out sekaligus untuk ${activeLogs.length} pengunjung aktif?`,
        )
    ) {
        activeLogs.forEach((log) => {
            router.post(
                `/guest-logs/${log.id}/checkout`,
                {},
                { preserveScroll: true },
            );
        });
    }
}

function renderCharts() {
    if (!hourlyChartCanvas.value || !categoryChartCanvas.value) return;

    if (hourlyChartInst) hourlyChartInst.destroy();
    if (categoryChartInst) categoryChartInst.destroy();

    // Chart 1: Hourly Bar Chart
    hourlyChartInst = new Chart(hourlyChartCanvas.value, {
        type: 'bar',
        data: {
            labels: props.hourlyLabels || [
                '08:00',
                '09:00',
                '10:00',
                '11:00',
                '12:00',
                '13:00',
                '14:00',
                '15:00',
            ],
            datasets: [
                {
                    label: 'Ruang Referensi',
                    data: props.hourlyRef || [2, 4, 5, 3, 2, 4, 3, 1],
                    backgroundColor: '#2563eb',
                    borderRadius: 6,
                },
                {
                    label: 'Ruang TIK',
                    data: props.hourlyTik || [3, 6, 7, 5, 3, 4, 3, 2],
                    backgroundColor: '#10b981',
                    borderRadius: 6,
                },
            ],
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: {
                legend: {
                    position: 'top',
                    labels: {
                        usePointStyle: true,
                        boxWidth: 8,
                        font: { size: 11 },
                    },
                },
            },
            scales: {
                y: {
                    beginAtZero: true,
                    ticks: { stepSize: 2, font: { size: 11 } },
                    grid: { color: '#f1f5f9' },
                },
                x: { ticks: { font: { size: 11 } }, grid: { display: false } },
            },
        },
    });

    // Chart 2: Category Doughnut Chart
    const catData = props.categoryStats || {
        Pelajar: 4,
        Mahasiswa: 8,
        'ASN/Pegawai': 3,
        Umum: 2,
    };
    categoryChartInst = new Chart(categoryChartCanvas.value, {
        type: 'doughnut',
        data: {
            labels: Object.keys(catData),
            datasets: [
                {
                    data: Object.values(catData),
                    backgroundColor: [
                        '#3b82f6',
                        '#10b981',
                        '#f59e0b',
                        '#6366f1',
                    ],
                    borderWidth: 2,
                    borderColor: '#ffffff',
                },
            ],
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            cutout: '65%',
            plugins: {
                legend: {
                    position: 'bottom',
                    labels: {
                        usePointStyle: true,
                        boxWidth: 8,
                        font: { size: 11 },
                    },
                },
            },
        },
    });
}

onMounted(() => {
    nextTick(() => {
        renderCharts();
    });
});

onUnmounted(() => {
    if (hourlyChartInst) hourlyChartInst.destroy();
    if (categoryChartInst) categoryChartInst.destroy();
});
</script>

<template>
    <Head title="Dashboard Analitik Kunjungan - Perpusda Subang" />

    <PendingInvitationsModal
        v-if="pendingInvitations && pendingInvitations.length > 0"
        :invitations="pendingInvitations"
    />

    <div
        class="flex h-full flex-1 flex-col gap-6 overflow-x-auto rounded-xl bg-slate-50/50 p-4 sm:p-6 lg:p-8"
    >
        <!-- Header Bar -->
        <div
            class="flex flex-col justify-between gap-4 rounded-2xl border border-slate-200 bg-white p-5 shadow-2xs sm:flex-row sm:items-center"
        >
            <div>
                <div class="flex items-center gap-2">
                    <h1 class="text-xl font-extrabold text-slate-900">
                        Dashboard Analitik Kunjungan
                    </h1>
                    <span
                        class="inline-flex items-center rounded-full border border-emerald-200 bg-emerald-50 px-2.5 py-0.5 text-xs font-bold text-emerald-700"
                    >
                        <span
                            class="mr-1.5 h-2 w-2 animate-pulse rounded-full bg-emerald-500"
                        ></span>
                        Live
                    </span>
                </div>
                <p class="mt-0.5 text-xs text-slate-500 sm:text-sm">
                    Dinas Kearsipan dan Perpustakaan Daerah Kabupaten Subang •
                    Ruang Referensi & Ruang TIK
                </p>
            </div>
            <div class="flex flex-wrap items-center gap-2.5">
                <a
                    href="/"
                    class="flex items-center gap-2 rounded-xl bg-slate-900 px-3.5 py-2 text-xs font-bold text-white shadow-sm transition hover:bg-slate-800"
                >
                    <i class="fa-solid fa-house"></i>
                    <span>Portal SIM-TAMU</span>
                </a>
                <a
                    href="/admin/guest-logs/export?format=excel"
                    class="flex items-center gap-2 rounded-xl bg-emerald-600 px-3.5 py-2 text-xs font-bold text-white shadow-sm transition hover:bg-emerald-700"
                >
                    <i class="fa-solid fa-file-excel"></i>
                    <span>Export Excel (.XLS)</span>
                </a>
                <a
                    href="/admin/guest-logs/export?format=csv"
                    class="flex items-center gap-2 rounded-xl bg-slate-700 px-3 py-2 text-xs font-bold text-white shadow-sm transition hover:bg-slate-600"
                >
                    <i class="fa-solid fa-file-csv text-emerald-400"></i>
                    <span>CSV</span>
                </a>
            </div>
        </div>

        <!-- 4 KPI Cards -->
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4">
            <!-- Total Pengunjung -->
            <div
                class="flex items-center justify-between rounded-2xl border border-slate-200 bg-white p-5 shadow-2xs transition hover:shadow-md"
            >
                <div>
                    <p
                        class="text-[11px] font-bold tracking-wider text-slate-500 uppercase"
                    >
                        Total Pengunjung
                    </p>
                    <div class="mt-1 flex items-baseline gap-2">
                        <h3 class="text-3xl font-extrabold text-slate-900">
                            {{
                                props.kpi?.total ?? props.guestLogs?.length ?? 0
                            }}
                        </h3>
                        <span class="text-xs font-semibold text-slate-500"
                            >Hari ini</span
                        >
                    </div>
                    <p class="mt-1.5 text-[11px] font-medium text-emerald-600">
                        <i class="fa-solid fa-database mr-1"></i>
                        <span
                            >All-Time:
                            <strong>{{
                                props.kpi?.total_all_time ??
                                props.kpi?.total ??
                                0
                            }}</strong>
                            terdata</span
                        >
                    </p>
                </div>
                <div
                    class="flex h-12 w-12 items-center justify-center rounded-2xl bg-slate-100 text-xl text-slate-700 shadow-inner"
                >
                    <i class="fa-solid fa-users"></i>
                </div>
            </div>

            <!-- Ruangan Referensi -->
            <div
                class="flex items-center justify-between rounded-2xl border border-blue-200/80 bg-white p-5 shadow-2xs transition hover:shadow-md"
            >
                <div>
                    <p
                        class="text-[11px] font-bold tracking-wider text-blue-600 uppercase"
                    >
                        Ruangan Referensi
                    </p>
                    <div class="mt-1 flex items-baseline gap-2">
                        <h3 class="text-3xl font-extrabold text-blue-900">
                            {{ props.kpi?.referensi ?? 0 }}
                        </h3>
                        <span
                            class="rounded-full bg-blue-100 px-2 py-0.5 text-[10px] font-bold text-blue-700"
                        >
                            {{ props.kpi?.ref_percentage ?? 0 }}%
                        </span>
                    </div>
                    <p class="mt-1.5 text-[11px] text-slate-500">
                        All-Time:
                        <strong>{{
                            props.kpi?.referensi_all ??
                            props.kpi?.referensi ??
                            0
                        }}</strong>
                        pengunjung
                    </p>
                </div>
                <div
                    class="flex h-12 w-12 items-center justify-center rounded-2xl bg-blue-50 text-xl text-blue-600 shadow-inner"
                >
                    <i class="fa-solid fa-book-open-reader"></i>
                </div>
            </div>

            <!-- Ruangan TIK -->
            <div
                class="flex items-center justify-between rounded-2xl border border-emerald-200/80 bg-white p-5 shadow-2xs transition hover:shadow-md"
            >
                <div>
                    <p
                        class="text-[11px] font-bold tracking-wider text-emerald-600 uppercase"
                    >
                        Ruangan TIK
                    </p>
                    <div class="mt-1 flex items-baseline gap-2">
                        <h3 class="text-3xl font-extrabold text-emerald-900">
                            {{ props.kpi?.tik ?? 0 }}
                        </h3>
                        <span
                            class="rounded-full bg-emerald-100 px-2 py-0.5 text-[10px] font-bold text-emerald-700"
                        >
                            {{ props.kpi?.tik_percentage ?? 0 }}%
                        </span>
                    </div>
                    <p class="mt-1.5 text-[11px] text-slate-500">
                        All-Time:
                        <strong>{{
                            props.kpi?.tik_all ?? props.kpi?.tik ?? 0
                        }}</strong>
                        pengunjung
                    </p>
                </div>
                <div
                    class="flex h-12 w-12 items-center justify-center rounded-2xl bg-emerald-50 text-xl text-emerald-600 shadow-inner"
                >
                    <i class="fa-solid fa-computer"></i>
                </div>
            </div>

            <!-- Sedang Berada di Ruangan -->
            <div
                class="flex items-center justify-between rounded-2xl border border-amber-200/80 bg-white p-5 shadow-2xs transition hover:shadow-md"
            >
                <div>
                    <p
                        class="text-[11px] font-bold tracking-wider text-amber-600 uppercase"
                    >
                        Sedang Di Ruangan
                    </p>
                    <div class="mt-1 flex items-baseline gap-2">
                        <h3 class="text-3xl font-extrabold text-amber-900">
                            {{ props.kpi?.active ?? 0 }}
                        </h3>
                        <span
                            class="inline-flex items-center gap-1 text-[10px] font-bold text-amber-600"
                        >
                            <span
                                class="h-2 w-2 animate-ping rounded-full bg-amber-500"
                            ></span>
                            Aktif
                        </span>
                    </div>
                    <p class="mt-1.5 text-[11px] text-slate-500">
                        Belum melakukan check-out
                    </p>
                </div>
                <div
                    class="flex h-12 w-12 items-center justify-center rounded-2xl bg-amber-50 text-xl text-amber-600 shadow-inner"
                >
                    <i class="fa-solid fa-user-clock"></i>
                </div>
            </div>
        </div>

        <!-- 4 Mini Insight Bar -->
        <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-4">
            <div
                class="flex items-center gap-3 rounded-2xl border border-slate-200 bg-white p-4 shadow-2xs"
            >
                <div
                    class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-blue-100 text-blue-700"
                >
                    <i class="fa-solid fa-qrcode text-base"></i>
                </div>
                <div class="min-w-0">
                    <p
                        class="text-[10px] font-bold tracking-wider text-slate-400 uppercase"
                    >
                        Adopsi Scan QR
                    </p>
                    <p class="text-sm font-extrabold text-slate-900">
                        {{ props.kpi?.qr_ratio ?? 0 }}% Pemustaka
                    </p>
                    <p class="text-[10px] text-slate-500">
                        {{ props.kpi?.qr_count ?? 0 }} QR vs
                        {{ props.kpi?.manual_count ?? 0 }} Manual
                    </p>
                </div>
            </div>

            <div
                class="flex items-center gap-3 rounded-2xl border border-slate-200 bg-white p-4 shadow-2xs"
            >
                <div
                    class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-amber-100 text-amber-700"
                >
                    <i class="fa-solid fa-chart-line text-base"></i>
                </div>
                <div class="min-w-0">
                    <p
                        class="text-[10px] font-bold tracking-wider text-slate-400 uppercase"
                    >
                        Jam Tersibuk (Peak)
                    </p>
                    <p class="text-sm font-extrabold text-slate-900">
                        {{ props.kpi?.peak_hour ?? '10:00 - 11:00' }}
                    </p>
                    <p class="text-[10px] text-slate-500">
                        Puncak kepadatan masuk
                    </p>
                </div>
            </div>

            <div
                class="flex items-center gap-3 rounded-2xl border border-slate-200 bg-white p-4 shadow-2xs"
            >
                <div
                    class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-emerald-100 text-emerald-700"
                >
                    <i class="fa-regular fa-clock text-base"></i>
                </div>
                <div class="min-w-0">
                    <p
                        class="text-[10px] font-bold tracking-wider text-slate-400 uppercase"
                    >
                        Rata-rata Durasi
                    </p>
                    <p class="text-sm font-extrabold text-slate-900">
                        {{ props.kpi?.avg_duration ?? '48 Menit' }}
                    </p>
                    <p class="text-[10px] text-slate-500">
                        Lama pemustaka di ruang
                    </p>
                </div>
            </div>

            <div
                class="flex items-center gap-3 rounded-2xl border border-slate-200 bg-white p-4 shadow-2xs"
            >
                <div
                    class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-lime-100 text-lime-800"
                >
                    <i class="fa-solid fa-door-open text-base"></i>
                </div>
                <div class="min-w-0">
                    <p
                        class="text-[10px] font-bold tracking-wider text-slate-400 uppercase"
                    >
                        Status Layanan
                    </p>
                    <p class="text-sm font-extrabold text-emerald-600">
                        Buka (08.00 - 16.00)
                    </p>
                    <p class="text-[10px] text-slate-500">Senin s/d Sabtu</p>
                </div>
            </div>
        </div>

        <!-- Grafik Analitik (Chart.js) -->
        <div class="grid grid-cols-1 gap-6 lg:grid-cols-12">
            <div
                class="rounded-2xl border border-slate-200 bg-white p-5 shadow-2xs lg:col-span-8"
            >
                <div class="mb-4 flex items-center justify-between">
                    <div>
                        <h3 class="text-base font-bold text-slate-900">
                            Tren Kunjungan per Jam (WIB)
                        </h3>
                        <p class="text-xs text-slate-500">
                            Kepadatan Ruangan Referensi vs Ruangan TIK
                        </p>
                    </div>
                    <span
                        class="rounded-lg bg-slate-100 px-2.5 py-1 text-xs font-semibold text-slate-600"
                        >Live Chart</span
                    >
                </div>
                <div class="h-64 w-full">
                    <canvas ref="hourlyChartCanvas"></canvas>
                </div>
            </div>

            <div
                class="flex flex-col justify-between rounded-2xl border border-slate-200 bg-white p-5 shadow-2xs lg:col-span-4"
            >
                <div>
                    <h3 class="text-base font-bold text-slate-900">
                        Kategori Pengunjung
                    </h3>
                    <p class="mb-4 text-xs text-slate-500">
                        Proporsi status pendidikan / pekerjaan
                    </p>
                </div>
                <div class="flex h-52 w-full items-center justify-center">
                    <canvas ref="categoryChartCanvas"></canvas>
                </div>
                <div
                    class="mt-3 border-t border-slate-100 pt-3 text-center text-xs text-slate-500"
                >
                    Terhubung langsung ke database SIM-TAMU
                </div>
            </div>
        </div>

        <!-- Analisis Mendalam: Top Keperluan & Top Asal -->
        <div class="grid grid-cols-1 gap-6 md:grid-cols-2">
            <!-- Top 5 Keperluan Kunjungan -->
            <div
                class="rounded-2xl border border-slate-200 bg-white p-5 shadow-2xs"
            >
                <div class="mb-4 flex items-center justify-between">
                    <div>
                        <h4 class="text-sm font-bold text-slate-900">
                            5 Keperluan Terbanyak
                        </h4>
                        <p class="text-xs text-slate-500">
                            Aktivitas utama pemustaka di perpustakaan
                        </p>
                    </div>
                    <span
                        class="rounded-full bg-blue-50 px-2.5 py-1 text-[10px] font-bold text-blue-700"
                        >Top Kegiatan</span
                    >
                </div>

                <div
                    v-if="props.topPurposes && props.topPurposes.length > 0"
                    class="space-y-3.5"
                >
                    <div
                        v-for="(item, idx) in props.topPurposes"
                        :key="idx"
                        class="space-y-1"
                    >
                        <div class="flex items-center justify-between text-xs">
                            <span
                                class="max-w-[240px] truncate font-semibold text-slate-800"
                                >{{ item.name }}</span
                            >
                            <span class="font-bold text-slate-900"
                                >{{ item.count }} orang ({{
                                    item.percentage
                                }}%)</span
                            >
                        </div>
                        <div
                            class="h-2 w-full overflow-hidden rounded-full bg-slate-100"
                        >
                            <div
                                class="h-full rounded-full bg-gradient-to-r from-blue-500 to-indigo-600 transition-all duration-500"
                                :style="{ width: item.percentage + '%' }"
                            ></div>
                        </div>
                    </div>
                </div>
                <div v-else class="space-y-3.5">
                    <div class="space-y-1">
                        <div class="flex items-center justify-between text-xs">
                            <span class="font-semibold text-slate-800"
                                >Akses Internet & Komputer Layanan</span
                            >
                            <span class="font-bold text-slate-900"
                                >8 orang (35%)</span
                            >
                        </div>
                        <div
                            class="h-2 w-full overflow-hidden rounded-full bg-slate-100"
                        >
                            <div
                                class="h-full rounded-full bg-blue-600"
                                style="width: 35%"
                            ></div>
                        </div>
                    </div>
                    <div class="space-y-1">
                        <div class="flex items-center justify-between text-xs">
                            <span class="font-semibold text-slate-800"
                                >Riset Skripsi & Naskah Kuno</span
                            >
                            <span class="font-bold text-slate-900"
                                >6 orang (26%)</span
                            >
                        </div>
                        <div
                            class="h-2 w-full overflow-hidden rounded-full bg-slate-100"
                        >
                            <div
                                class="h-full rounded-full bg-indigo-600"
                                style="width: 26%"
                            ></div>
                        </div>
                    </div>
                    <div class="space-y-1">
                        <div class="flex items-center justify-between text-xs">
                            <span class="font-semibold text-slate-800"
                                >Pencarian Koleksi Referensi &
                                Ensiklopedia</span
                            >
                            <span class="font-bold text-slate-900"
                                >5 orang (22%)</span
                            >
                        </div>
                        <div
                            class="h-2 w-full overflow-hidden rounded-full bg-slate-100"
                        >
                            <div
                                class="h-full rounded-full bg-teal-600"
                                style="width: 22%"
                            ></div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Top 5 Asal Instansi / Sekolah -->
            <div
                class="rounded-2xl border border-slate-200 bg-white p-5 shadow-2xs"
            >
                <div class="mb-4 flex items-center justify-between">
                    <div>
                        <h4 class="text-sm font-bold text-slate-900">
                            5 Asal Instansi / Sekolah Terbanyak
                        </h4>
                        <p class="text-xs text-slate-500">
                            Distribusi wilayah & sekolah pengunjung
                        </p>
                    </div>
                    <span
                        class="rounded-full bg-emerald-50 px-2.5 py-1 text-[10px] font-bold text-emerald-700"
                        >Top Asal</span
                    >
                </div>

                <div
                    v-if="
                        props.topInstitutions &&
                        props.topInstitutions.length > 0
                    "
                    class="space-y-3"
                >
                    <div
                        v-for="(item, idx) in props.topInstitutions"
                        :key="idx"
                        class="flex items-center justify-between rounded-xl border border-slate-100 bg-slate-50/60 p-2.5 transition hover:bg-slate-100/70"
                    >
                        <div class="flex min-w-0 items-center gap-2.5">
                            <span
                                :class="[
                                    'flex h-6 w-6 shrink-0 items-center justify-center rounded-lg text-xs font-extrabold',
                                    idx === 0
                                        ? 'bg-amber-400 text-amber-950'
                                        : idx === 1
                                          ? 'bg-slate-300 text-slate-800'
                                          : idx === 2
                                            ? 'bg-amber-600 text-white'
                                            : 'bg-slate-200 text-slate-700',
                                ]"
                            >
                                {{ idx + 1 }}
                            </span>
                            <span
                                class="truncate text-xs font-bold text-slate-800"
                                :title="item.name"
                                >{{ item.name }}</span
                            >
                        </div>
                        <span
                            class="rounded-lg border border-slate-200 bg-white px-2.5 py-1 text-xs font-extrabold text-blue-700 shadow-2xs"
                        >
                            {{ item.count }} orang
                        </span>
                    </div>
                </div>
                <div v-else class="space-y-3">
                    <div
                        class="flex items-center justify-between rounded-xl border border-slate-100 bg-slate-50/60 p-2.5"
                    >
                        <div class="flex items-center gap-2.5">
                            <span
                                class="flex h-6 w-6 items-center justify-center rounded-lg bg-amber-400 text-xs font-extrabold text-amber-950"
                                >1</span
                            >
                            <span class="text-xs font-bold text-slate-800"
                                >Universitas Mandiri Subang</span
                            >
                        </div>
                        <span
                            class="rounded-lg border border-slate-200 bg-white px-2.5 py-1 text-xs font-extrabold text-blue-700"
                            >7 orang</span
                        >
                    </div>
                    <div
                        class="flex items-center justify-between rounded-xl border border-slate-100 bg-slate-50/60 p-2.5"
                    >
                        <div class="flex items-center gap-2.5">
                            <span
                                class="flex h-6 w-6 items-center justify-center rounded-lg bg-slate-300 text-xs font-extrabold text-slate-800"
                                >2</span
                            >
                            <span class="text-xs font-bold text-slate-800"
                                >SMAN 1 Subang</span
                            >
                        </div>
                        <span
                            class="rounded-lg border border-slate-200 bg-white px-2.5 py-1 text-xs font-extrabold text-blue-700"
                            >5 orang</span
                        >
                    </div>
                    <div
                        class="flex items-center justify-between rounded-xl border border-slate-100 bg-slate-50/60 p-2.5"
                    >
                        <div class="flex items-center gap-2.5">
                            <span
                                class="flex h-6 w-6 items-center justify-center rounded-lg bg-amber-600 text-xs font-extrabold text-white"
                                >3</span
                            >
                            <span class="text-xs font-bold text-slate-800"
                                >Kecamatan Subang Kota</span
                            >
                        </div>
                        <span
                            class="rounded-lg border border-slate-200 bg-white px-2.5 py-1 text-xs font-extrabold text-blue-700"
                            >4 orang</span
                        >
                    </div>
                </div>
            </div>
        </div>

        <!-- Tabel Log Kunjungan Real-Time -->
        <div
            class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-2xs"
        >
            <div
                class="flex flex-col justify-between gap-4 border-b border-slate-200 p-5 lg:flex-row lg:items-center"
            >
                <div>
                    <div class="flex items-center gap-2">
                        <h3 class="text-base font-bold text-slate-900">
                            Data Log Kunjungan Terbaru
                        </h3>
                        <span
                            class="rounded-full bg-blue-100 px-2 py-0.5 text-[11px] font-bold text-blue-800"
                        >
                            {{ filteredGuestLogs.length }} Data
                        </span>
                    </div>
                    <p class="text-xs text-slate-500">
                        Daftar kehadiran pengunjung ruangan real-time
                    </p>
                </div>

                <!-- Filter & Pencarian -->
                <div class="flex flex-wrap items-center gap-2.5">
                    <div class="relative">
                        <i
                            class="fa-solid fa-magnifying-glass absolute top-1/2 left-3 -translate-y-1/2 text-xs text-slate-400"
                        ></i>
                        <input
                            type="text"
                            v-model="searchQuery"
                            placeholder="Cari nama / instansi..."
                            class="w-44 rounded-xl border border-slate-200 bg-slate-50 py-2 pr-3 pl-8 text-xs outline-none focus:ring-2 focus:ring-blue-500 sm:w-52"
                        />
                    </div>

                    <select
                        v-model="filterRoom"
                        class="rounded-xl border border-slate-200 bg-slate-50 px-3 py-2 text-xs font-semibold text-slate-700 outline-none"
                    >
                        <option value="all">Semua Ruangan</option>
                        <option value="referensi">Ruang Referensi</option>
                        <option value="tik">Ruang TIK</option>
                    </select>

                    <select
                        v-model="filterStatus"
                        class="rounded-xl border border-slate-200 bg-slate-50 px-3 py-2 text-xs font-semibold text-slate-700 outline-none"
                    >
                        <option value="all">Semua Status</option>
                        <option value="active">Sedang di Ruangan</option>
                        <option value="completed">Sudah Check-Out</option>
                    </select>

                    <button
                        v-if="activeVisitorsCount > 0"
                        type="button"
                        @click="handleCheckoutAll"
                        class="flex items-center gap-1.5 rounded-xl bg-amber-500 px-3 py-2 text-xs font-bold text-white shadow-xs transition hover:bg-amber-600"
                    >
                        <i class="fa-solid fa-right-from-bracket"></i>
                        <span>Check-Out Semua ({{ activeVisitorsCount }})</span>
                    </button>
                </div>
            </div>

            <!-- Tabel Responsif -->
            <div class="overflow-x-auto">
                <table class="w-full border-collapse text-left">
                    <thead>
                        <tr
                            class="border-b border-slate-200 bg-slate-50 text-[11px] font-bold tracking-wider text-slate-500 uppercase"
                        >
                            <th class="px-4 py-3.5">Waktu Masuk</th>
                            <th class="px-4 py-3.5">Nama Pengunjung</th>
                            <th class="px-4 py-3.5">Kategori & Asal</th>
                            <th class="px-4 py-3.5">Ruangan</th>
                            <th class="px-4 py-3.5">Keperluan</th>
                            <th class="px-4 py-3.5">Metode</th>
                            <th class="px-4 py-3.5 text-right">
                                Status / Aksi
                            </th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 text-xs sm:text-sm">
                        <tr v-if="filteredGuestLogs.length === 0">
                            <td
                                colspan="7"
                                class="py-8 text-center text-xs text-slate-400"
                            >
                                <i
                                    class="fa-regular fa-folder-open mb-2 block text-2xl"
                                ></i>
                                Tidak ada data pengunjung yang sesuai filter.
                            </td>
                        </tr>
                        <tr
                            v-for="log in filteredGuestLogs"
                            :key="log.id"
                            class="transition hover:bg-slate-50/80"
                        >
                            <td class="px-4 py-3.5 whitespace-nowrap">
                                <span class="font-bold text-slate-900">{{
                                    log.check_in
                                }}</span>
                                <span
                                    class="block font-mono text-[10px] text-slate-400"
                                    >#{{ log.log_code }}</span
                                >
                            </td>
                            <td class="px-4 py-3.5">
                                <p class="font-bold text-slate-900">
                                    {{ log.visitor_name }}
                                </p>
                                <span
                                    v-if="log.member_number"
                                    class="font-mono text-[10px] text-blue-600"
                                    >Anggota: {{ log.member_number }}</span
                                >
                                <span v-else class="text-[10px] text-slate-400"
                                    >Non-Anggota</span
                                >
                            </td>
                            <td class="px-4 py-3.5">
                                <span
                                    class="rounded bg-slate-100 px-2 py-0.5 text-[11px] font-semibold text-slate-700"
                                    >{{ log.category }}</span
                                >
                                <p
                                    class="mt-0.5 max-w-[180px] truncate text-xs text-slate-500"
                                    :title="log.institution_or_district"
                                >
                                    {{ log.institution_or_district }}
                                </p>
                            </td>
                            <td class="px-4 py-3.5 whitespace-nowrap">
                                <span
                                    v-if="log.room_slug === 'referensi'"
                                    class="inline-flex items-center gap-1.5 rounded-lg border border-blue-200 bg-blue-50 px-2.5 py-1 text-[11px] font-bold text-blue-700"
                                >
                                    <i class="fa-solid fa-book-open-reader"></i>
                                    Referensi
                                </span>
                                <span
                                    v-else
                                    class="inline-flex items-center gap-1.5 rounded-lg border border-emerald-200 bg-emerald-50 px-2.5 py-1 text-[11px] font-bold text-emerald-700"
                                >
                                    <i class="fa-solid fa-computer"></i> Ruang
                                    TIK
                                </span>
                            </td>
                            <td class="max-w-[200px] px-4 py-3.5">
                                <p
                                    class="truncate text-xs text-slate-700"
                                    :title="log.purpose"
                                >
                                    {{ log.purpose }}
                                </p>
                            </td>
                            <td class="px-4 py-3.5 whitespace-nowrap">
                                <span
                                    v-if="log.entry_method === 'google_form'"
                                    class="text-[11px] font-semibold text-emerald-700"
                                >
                                    <i
                                        class="fa-brands fa-google mr-1 text-emerald-600"
                                    ></i
                                    >Google Form
                                </span>
                                <span
                                    v-else-if="log.entry_method === 'qr_scan'"
                                    class="text-[11px] font-medium text-slate-600"
                                >
                                    <i
                                        class="fa-solid fa-qrcode mr-1 text-blue-600"
                                    ></i
                                    >Scan QR
                                </span>
                                <span
                                    v-else
                                    class="text-[11px] font-medium text-amber-700"
                                >
                                    <i
                                        class="fa-solid fa-user-pen mr-1 text-amber-600"
                                    ></i
                                    >Manual
                                </span>
                            </td>
                            <td
                                class="px-4 py-3.5 text-right whitespace-nowrap"
                            >
                                <button
                                    v-if="!log.check_out"
                                    type="button"
                                    @click="handleCheckout(log.id)"
                                    class="rounded-lg bg-amber-100 px-3 py-1.5 text-[11px] font-bold text-amber-800 transition hover:bg-amber-200"
                                >
                                    <i
                                        class="fa-solid fa-right-from-bracket mr-1"
                                    ></i
                                    >Check-Out
                                </button>
                                <span
                                    v-else
                                    class="inline-flex items-center gap-1 text-[11px] font-semibold text-slate-400"
                                >
                                    <i
                                        class="fa-solid fa-circle-check text-emerald-500"
                                    ></i>
                                    Keluar {{ log.check_out }}
                                </span>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</template>
