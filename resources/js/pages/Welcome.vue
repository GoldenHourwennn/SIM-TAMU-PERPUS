<script setup lang="ts">
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import { Chart, registerables } from 'chart.js';
import QRCode from 'qrcode';
import { computed, nextTick, onMounted, onUnmounted, ref, watch } from 'vue';

Chart.register(...registerables);

interface VisitPurpose {
    id: number;
    room_id: number;
    purpose_name: string;
    is_active: boolean;
}

interface Room {
    id: number;
    room_code: string;
    room_name: string;
    slug: string;
    is_active: boolean;
    purposes: VisitPurpose[];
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
    rooms: Room[];
    guestLogs: GuestLogItem[];
    kpi: {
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
        gform_count?: number;
        qr_ratio?: number;
        peak_hour?: string;
        avg_duration?: string;
        is_fallback?: boolean;
    };
    hourlyLabels: string[];
    hourlyRef: number[];
    hourlyTik: number[];
    categoryStats: Record<string, number>;
    topPurposes?: Array<{ name: string; count: number; percentage: number }>;
    topInstitutions?: Array<{
        name: string;
        count: number;
        percentage: number;
    }>;
    initialRoom?: string;
    initialMode?: 'portal' | 'form' | 'admin';
    hasScannedRoom?: boolean;
    localWifiUrl?: string;
    serverHostUrl?: string;
}>();

const page = usePage();

// URL Query detection on initial script evaluation
const urlParams =
    typeof window !== 'undefined'
        ? new URLSearchParams(window.location.search)
        : null;
const queryRoomParam = urlParams?.get('ruang') || null;
const isScanned = Boolean(
    props.hasScannedRoom ||
    (queryRoomParam &&
        (queryRoomParam === 'referensi' || queryRoomParam === 'tik')),
);

// Current active view: 'portal' (Tampilan Awal Masuk Web) vs 'form' (Halaman Kedua: Form & Portal) vs 'admin' (Dashboard Petugas)
const currentMode = ref<'portal' | 'form' | 'admin'>(
    props.initialMode === 'admin'
        ? 'admin'
        : props.initialMode === 'form' || isScanned
          ? 'form'
          : 'portal',
);
const portalTab = ref<'guest' | 'admin'>('guest');
const adminTab = ref<'dashboard' | 'logs' | 'qrcodes' | 'gform'>('dashboard');

// Active selected room in Portal
const selectedRoomSlug = ref<string>(
    queryRoomParam &&
        (queryRoomParam === 'referensi' || queryRoomParam === 'tik')
        ? queryRoomParam
        : props.initialRoom || 'referensi',
);

// Target URL mode for QR Codes: 'gform' | 'wifi' | 'origin' | 'official' | 'custom'
const DEFAULT_GFORM_URL =
    'https://docs.google.com/forms/d/e/1FAIpQLSce1BPVTvKE7A-4KPvQr-UpHTDSP24xzpGXt3gC9rPiG5X5Dw/viewform?usp=sharing&ouid=109103887091043763945';
const DEFAULT_GFORM_REF_URL =
    'https://docs.google.com/forms/d/e/1FAIpQLSce1BPVTvKE7A-4KPvQr-UpHTDSP24xzpGXt3gC9rPiG5X5Dw/viewform?usp=pp_url&entry.1072049209=Ruang+Referensi&ouid=109103887091043763945';
const DEFAULT_GFORM_TIK_URL =
    'https://docs.google.com/forms/d/e/1FAIpQLSce1BPVTvKE7A-4KPvQr-UpHTDSP24xzpGXt3gC9rPiG5X5Dw/viewform?usp=pp_url&entry.1072049209=Ruangan+TIK&ouid=109103887091043763945';

function getInitialGform(key: string, fallback: string): string {
    if (typeof window === 'undefined') return fallback;
    const val = localStorage.getItem(key);
    // Jika masih menyimpan link lama forms.gle tanpa ouid, otomatis mutakhirkan ke link baru yang diberikan pengguna
    if (
        !val ||
        val === 'https://forms.gle/UCTY1myNPGo9ni2aA' ||
        !val.includes('109103887091043763945')
    ) {
        localStorage.setItem(key, fallback);
        return fallback;
    }
    return val;
}

const qrTargetMode = ref<'gform' | 'wifi' | 'origin' | 'official' | 'custom'>(
    (typeof window !== 'undefined' &&
        (localStorage.getItem('simtamu_qr_target_mode') as any)) ||
        'gform',
);
const googleFormUrl = ref(
    getInitialGform('simtamu_gform_url', DEFAULT_GFORM_URL),
);
const googleFormRefUrl = ref(
    getInitialGform('simtamu_gform_ref_url', DEFAULT_GFORM_REF_URL),
);
const googleFormTikUrl = ref(
    getInitialGform('simtamu_gform_tik_url', DEFAULT_GFORM_TIK_URL),
);
const customQrBaseUrl = ref('');

function resetGformRefUrl() {
    googleFormRefUrl.value = DEFAULT_GFORM_REF_URL;
    if (typeof window !== 'undefined') {
        localStorage.setItem('simtamu_gform_ref_url', DEFAULT_GFORM_REF_URL);
    }
    showToast(
        'Tautan Google Form Ruang Referensi berhasil disesuaikan ke default resmi.',
        'info',
    );
}

function resetGformTikUrl() {
    googleFormTikUrl.value = DEFAULT_GFORM_TIK_URL;
    if (typeof window !== 'undefined') {
        localStorage.setItem('simtamu_gform_tik_url', DEFAULT_GFORM_TIK_URL);
    }
    showToast(
        'Tautan Google Form Ruangan TIK berhasil disesuaikan ke default resmi.',
        'info',
    );
}

const activeQrBaseUrl = computed(() => {
    if (qrTargetMode.value === 'gform') {
        return googleFormUrl.value;
    }
    if (qrTargetMode.value === 'official') {
        return 'https://perpusda.subang.go.id';
    }
    if (qrTargetMode.value === 'custom' && customQrBaseUrl.value.trim()) {
        return customQrBaseUrl.value.trim().replace(/\/$/, '');
    }
    if (qrTargetMode.value === 'wifi' && props.localWifiUrl) {
        return props.localWifiUrl.replace(/\/$/, '');
    }
    return typeof window !== 'undefined'
        ? window.location.origin
        : 'http://localhost:8000';
});

const getRoomQrUrl = (roomSlug: string) => {
    if (qrTargetMode.value === 'gform') {
        if (roomSlug === 'referensi') {
            return googleFormRefUrl.value || DEFAULT_GFORM_REF_URL;
        }
        if (roomSlug === 'tik') {
            return googleFormTikUrl.value || DEFAULT_GFORM_TIK_URL;
        }
        return googleFormUrl.value || DEFAULT_GFORM_URL;
    }
    return `${activeQrBaseUrl.value}/?ruang=${roomSlug}`;
};

// Live Time WIB
const liveTime = ref('');
const liveDate = ref('');
let timerInterval: any = null;

function updateClock() {
    const now = new Date();
    const hours = String(now.getHours()).padStart(2, '0');
    const minutes = String(now.getMinutes()).padStart(2, '0');
    const seconds = String(now.getSeconds()).padStart(2, '0');
    liveTime.value = `${hours}:${minutes}:${seconds} WIB`;

    const options: Intl.DateTimeFormatOptions = {
        weekday: 'long',
        year: 'numeric',
        month: 'long',
        day: 'numeric',
    };
    liveDate.value = now.toLocaleDateString('id-ID', options);
}

// Fallback purposes if database is empty
const defaultPurposes: Record<string, string[]> = {
    referensi: [
        'Riset / Penyusunan Skripsi & Tesis',
        'Membaca Koleksi Referensi & Literatur Khusus',
        'Pencarian Arsip & Dokumen Daerah Subang',
        'Mengerjakan Tugas Akademik (Baca di Tempat)',
        'Konsultasi Literatur dengan Pustakawan',
    ],
    tik: [
        'Akses Komputer & Layanan Internet Gratis',
        'Pengerjaan Tugas Sekolah / Kuliah Digital',
        'Akses E-Book / Perpustakaan Digital (iSubang)',
        'Pelatihan / Literasi Digital & TIK',
        'Pencetakan / Pengolahan Dokumen',
    ],
};

const currentRoomPurposes = computed(() => {
    const r = props.rooms?.find((item) => item.slug === selectedRoomSlug.value);
    if (r && r.purposes && r.purposes.length > 0) {
        return r.purposes.map((p) => p.purpose_name);
    }
    return defaultPurposes[selectedRoomSlug.value] || defaultPurposes.referensi;
});

// Toast notification system
interface ToastItem {
    id: number;
    message: string;
    type: 'success' | 'info' | 'error';
}
const toasts = ref<ToastItem[]>([]);
let toastCounter = 0;

function showToast(
    message: string,
    type: 'success' | 'info' | 'error' = 'success',
) {
    const id = ++toastCounter;
    toasts.value.push({ id, message, type });
    setTimeout(() => {
        toasts.value = toasts.value.filter((t) => t.id !== id);
    }, 3500);
}

// Check-in Form
const portalForm = useForm({
    room_slug: selectedRoomSlug.value,
    visitor_name: '',
    member_number: '',
    phone_number: '',
    category: 'Mahasiswa' as 'Pelajar' | 'Mahasiswa' | 'ASN/Pegawai' | 'Umum',
    institution_or_district: '',
    purpose: '',
    entry_method: 'qr_scan' as 'qr_scan' | 'manual_admin',
});

const manualForm = useForm({
    room_slug: 'referensi',
    visitor_name: '',
    member_number: '',
    phone_number: '',
    category: 'Pelajar' as 'Pelajar' | 'Mahasiswa' | 'ASN/Pegawai' | 'Umum',
    institution_or_district: '',
    purpose: '',
    entry_method: 'manual_admin' as const,
});

// Modal and Receipt State
const showPortalReceipt = ref(false);
const latestReceipt = ref<any>(null);
const showManualModal = ref(false);
const showClearAllModal = ref(false);
const isClearingLogs = ref(false);
const clearScope = ref<'all' | 'referensi' | 'tik'>('all');

const countToClear = computed(() => {
    if (clearScope.value === 'all') {
        return localGuestLogs.value.length;
    }
    return localGuestLogs.value.filter((l) => l.room_slug === clearScope.value)
        .length;
});

// Filter, Search, Pagination & Detail Modal in Admin Table
const searchQuery = ref('');
const filterRoom = ref('all');
const filterCategory = ref('all');
const filterStatus = ref<'all' | 'active' | 'completed'>('all');
const filterMethod = ref<'all' | 'google_form' | 'qr_scan' | 'manual_admin'>(
    'all',
);
const perPage = ref(10);
const currentPage = ref(1);
const showDetailModal = ref(false);
const selectedLogDetail = ref<GuestLogItem | null>(null);

function viewLogDetail(log: GuestLogItem) {
    selectedLogDetail.value = log;
    showDetailModal.value = true;
}

function resetFilters() {
    searchQuery.value = '';
    filterRoom.value = 'all';
    filterCategory.value = 'all';
    filterStatus.value = 'all';
    filterMethod.value = 'all';
    currentPage.value = 1;
}

const hasActiveFilters = computed(() => {
    return (
        searchQuery.value.trim() !== '' ||
        filterRoom.value !== 'all' ||
        filterCategory.value !== 'all' ||
        filterStatus.value !== 'all' ||
        filterMethod.value !== 'all'
    );
});

const localGuestLogs = ref<GuestLogItem[]>([...(props.guestLogs || [])]);

watch(
    () => props.guestLogs,
    (newLogs) => {
        if (newLogs) {
            localGuestLogs.value = [...newLogs];
        }
    },
    { deep: true },
);

const isAutoSyncing = ref(false);
const autoSyncEnabled = ref(true);
let autoSyncInterval: ReturnType<typeof setInterval> | null = null;

async function runAutoSync(showManualToast: boolean = false) {
    if (isAutoSyncing.value || isClearingLogs.value) return;
    isAutoSyncing.value = true;
    try {
        const response = await fetch('/admin/google-form/auto-sync', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                Accept: 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
            },
            body: JSON.stringify({
                sheet_csv_url: syncSheetForm.sheet_csv_url || undefined,
            }),
        });

        if (response.ok) {
            const data = await response.json();
            if (
                data.success &&
                data.updated_logs &&
                data.updated_logs.length > 0
            ) {
                for (const updatedLog of data.updated_logs) {
                    const idx = localGuestLogs.value.findIndex(
                        (l) =>
                            l.id === updatedLog.id ||
                            l.log_code === updatedLog.log_code,
                    );
                    if (idx !== -1) {
                        localGuestLogs.value[idx] = updatedLog;
                    }
                }
            }
            if (data.success && data.new_logs && data.new_logs.length > 0) {
                for (const newLog of data.new_logs) {
                    if (
                        !localGuestLogs.value.some(
                            (l) =>
                                l.id === newLog.id ||
                                l.log_code === newLog.log_code,
                        )
                    ) {
                        localGuestLogs.value.unshift(newLog);
                    }
                }
                const first = data.new_logs[0];
                showToast(
                    `Data Otomatis Masuk! Tanggapan Google Form baru atas nama "${first.visitor_name}" (${first.room_name}) telah dicatat di Data Log.`,
                    'success',
                );
                router.reload({
                    only: [
                        'kpi',
                        'guestLogs',
                        'hourlyLabels',
                        'hourlyRef',
                        'hourlyTik',
                        'categoryStats',
                        'topPurposes',
                        'topInstitutions',
                    ],
                });
            } else if (showManualToast) {
                showToast(
                    data.message ||
                        'Data Log sudah mutakhir. Tidak ada data Google Form baru.',
                    'info',
                );
            }
        }
    } catch {
        if (showManualToast) {
            showToast('Koneksi sinkronisasi gagal diperiksa.', 'info');
        }
    } finally {
        isAutoSyncing.value = false;
    }
}

const activeVisitorsCount = computed(() => {
    return localGuestLogs.value.filter((l) => l.is_active).length;
});

const filteredGuestLogs = computed(() => {
    return localGuestLogs.value.filter((log) => {
        const matchRoom =
            filterRoom.value === 'all' || log.room_slug === filterRoom.value;
        const matchCategory =
            filterCategory.value === 'all' ||
            log.category === filterCategory.value;
        const matchStatus =
            filterStatus.value === 'all' ||
            (filterStatus.value === 'active' && log.is_active) ||
            (filterStatus.value === 'completed' && !log.is_active);
        const matchMethod =
            filterMethod.value === 'all' ||
            log.entry_method === filterMethod.value;
        const q = searchQuery.value.toLowerCase().trim();
        const matchQuery =
            !q ||
            log.visitor_name.toLowerCase().includes(q) ||
            log.institution_or_district.toLowerCase().includes(q) ||
            (log.purpose && log.purpose.toLowerCase().includes(q)) ||
            (log.member_number &&
                log.member_number.toLowerCase().includes(q)) ||
            (log.phone_number && log.phone_number.toLowerCase().includes(q)) ||
            (log.log_code && log.log_code.toLowerCase().includes(q)) ||
            (log.entry_method && log.entry_method.toLowerCase().includes(q)) ||
            (q === 'google' && log.entry_method === 'google_form') ||
            (q === 'gform' && log.entry_method === 'google_form') ||
            (q === 'qr' && log.entry_method === 'qr_scan');
        return (
            matchRoom &&
            matchCategory &&
            matchStatus &&
            matchMethod &&
            matchQuery
        );
    });
});

watch(
    [
        searchQuery,
        filterRoom,
        filterCategory,
        filterStatus,
        filterMethod,
        perPage,
    ],
    () => {
        currentPage.value = 1;
    },
);

const totalPages = computed(() => {
    if (perPage.value === 0) return 1;
    return Math.max(
        1,
        Math.ceil(filteredGuestLogs.value.length / perPage.value),
    );
});

const paginatedGuestLogs = computed(() => {
    if (perPage.value === 0) return filteredGuestLogs.value;
    const start = (currentPage.value - 1) * perPage.value;
    return filteredGuestLogs.value.slice(start, start + perPage.value);
});

const displayedPages = computed(() => {
    const total = totalPages.value;
    const current = currentPage.value;
    const delta = 2;
    const pages: (number | string)[] = [];

    for (let i = 1; i <= total; i++) {
        if (
            i === 1 ||
            i === total ||
            (i >= current - delta && i <= current + delta)
        ) {
            pages.push(i);
        } else if (pages[pages.length - 1] !== '...') {
            pages.push('...');
        }
    }
    return pages;
});

function getInitials(name: string): string {
    if (!name) return 'P';
    const parts = name.trim().split(/\s+/);
    if (parts.length >= 2) {
        return (parts[0][0] + parts[1][0]).toUpperCase();
    }
    return parts[0].substring(0, 2).toUpperCase();
}

function getCategoryBadgeClass(category: string): string {
    switch (category) {
        case 'Mahasiswa':
            return 'bg-indigo-50 text-indigo-700 border border-indigo-200/80';
        case 'Pelajar':
            return 'bg-sky-50 text-sky-700 border border-sky-200/80';
        case 'ASN/Pegawai':
            return 'bg-amber-50 text-amber-800 border border-amber-200/80';
        default:
            return 'bg-emerald-50 text-emerald-700 border border-emerald-200/80';
    }
}

function getAvatarBgClass(category: string): string {
    switch (category) {
        case 'Mahasiswa':
            return 'bg-gradient-to-br from-indigo-500 to-purple-600 text-white';
        case 'Pelajar':
            return 'bg-gradient-to-br from-sky-500 to-blue-600 text-white';
        case 'ASN/Pegawai':
            return 'bg-gradient-to-br from-amber-500 to-orange-600 text-white';
        default:
            return 'bg-gradient-to-br from-emerald-500 to-teal-600 text-white';
    }
}

// Google Form Integration States & Handlers
const gformTestForm = useForm({
    room_slug: 'referensi',
    visitor_name: '',
    category: 'Mahasiswa',
    institution_or_district: 'Universitas Subang (UNSUB)',
    purpose: 'Riset Literatur & Referensi Skripsi',
});

const syncSheetForm = useForm({
    sheet_csv_url: '',
    csv_text: '',
});

const webhookEndpointUrl = computed(() => {
    const base =
        typeof window !== 'undefined' && window.location.origin
            ? window.location.origin
            : props.serverHostUrl || 'http://localhost:8000';
    return `${base}/api/webhooks/google-form`;
});

const appsScriptCode = computed(() => {
    const url = webhookEndpointUrl.value;
    return `/**
 * Script Integrasi Otomatis Google Form ke SIM-TAMU Perpusda Subang
 * Formulir: https://docs.google.com/forms/d/e/1FAIpQLSce1BPVTvKE7A-4KPvQr-UpHTDSP24xzpGXt3gC9rPiG5X5Dw/viewform?usp=sharing&ouid=109103887091043763945
 * Webhook SIM-TAMU: ${url}
 */
function onFormSubmit(e) {
  var webhookUrl = "${url}";
  var payload = {};

  if (e && e.namedValues) {
    for (var key in e.namedValues) {
      payload[key] = e.namedValues[key][0];
    }
  } else if (e && e.response) {
    var items = e.response.getItemResponses();
    for (var i = 0; i < items.length; i++) {
      payload[items[i].getItem().getTitle()] = items[i].getResponse();
    }
  }

  var options = {
    method: "post",
    contentType: "application/json",
    payload: JSON.stringify(payload),
    muteHttpExceptions: true
  };

  try {
    var response = UrlFetchApp.fetch(webhookUrl, options);
    Logger.log("Berhasil terkirim ke SIM-TAMU: " + response.getContentText());
  } catch (err) {
    Logger.log("Gagal mengirim webhook: " + err.toString());
  }
}`;
});

async function copyWebhookUrl() {
    try {
        if (typeof navigator !== 'undefined' && navigator.clipboard) {
            await navigator.clipboard.writeText(webhookEndpointUrl.value);
            showToast(
                'Tautan Webhook Google Form berhasil disalin ke clipboard!',
                'success',
            );
        } else {
            prompt('Salin URL Webhook SIM-TAMU:', webhookEndpointUrl.value);
        }
    } catch {
        prompt('Salin URL Webhook SIM-TAMU:', webhookEndpointUrl.value);
    }
}

async function copyAppsScriptCode() {
    try {
        if (typeof navigator !== 'undefined' && navigator.clipboard) {
            await navigator.clipboard.writeText(appsScriptCode.value);
            showToast(
                'Kode Google Apps Script berhasil disalin! Silakan tempel di Spreadsheet/Form.',
                'success',
            );
        } else {
            prompt('Salin Kode Google Apps Script:', appsScriptCode.value);
        }
    } catch {
        prompt('Salin Kode Google Apps Script:', appsScriptCode.value);
    }
}

function quickTestGoogleForm(roomSlug: string = 'referensi') {
    router.post(
        '/admin/google-form/test',
        { room_slug: roomSlug },
        {
            preserveScroll: true,
            onSuccess: () => {
                showToast(
                    `Simulasi respon Google Form (${roomSlug === 'referensi' ? 'Ruang Referensi' : 'Ruangan TIK'}) berhasil dicatat di log!`,
                    'success',
                );
            },
        },
    );
}

function submitGformTest() {
    gformTestForm.post('/admin/google-form/test', {
        preserveScroll: true,
        onSuccess: () => {
            showToast(
                `Data Google Form atas nama ${gformTestForm.visitor_name || 'Pemustaka'} berhasil masuk ke Log Buku Tamu!`,
                'success',
            );
            gformTestForm.reset('visitor_name');
        },
    });
}

function submitSyncSheet() {
    syncSheetForm.post('/admin/google-form/sync', {
        preserveScroll: true,
        onSuccess: () => {
            showToast('Sinkronisasi data Google Sheet selesai!', 'success');
        },
        onError: () => {
            showToast(
                syncSheetForm.errors.sheet_csv_url ||
                    'Sinkronisasi data Google Sheet gagal. Periksa kembali URL/CSV.',
                'error',
            );
        },
    });
}

function handleCheckoutAll() {
    const count = activeVisitorsCount.value;
    if (count === 0) {
        showToast('Tidak ada pengunjung yang sedang aktif di ruangan.', 'info');
        return;
    }
    if (
        confirm(
            `Yakin ingin melakukan check-out sekaligus untuk seluruh (${count}) pengunjung yang masih berada di ruangan?`,
        )
    ) {
        router.post(
            '/guest-logs/checkout-all',
            {
                room_slug: filterRoom.value !== 'all' ? filterRoom.value : null,
            },
            {
                preserveScroll: true,
                onSuccess: () => {
                    showToast(
                        `Berhasil check-out serentak untuk seluruh (${count}) pengunjung!`,
                        'success',
                    );
                    const now = new Date();
                    const hh = String(now.getHours()).padStart(2, '0');
                    const mm = String(now.getMinutes()).padStart(2, '0');
                    localGuestLogs.value.forEach((l) => {
                        if (
                            filterRoom.value === 'all' ||
                            l.room_slug === filterRoom.value
                        ) {
                            if (!l.check_out) {
                                l.check_out = `${hh}:${mm}`;
                                l.is_active = false;
                            }
                        }
                    });
                    if (
                        latestReceipt.value &&
                        !latestReceipt.value.checked_out
                    ) {
                        latestReceipt.value.checked_out = true;
                    }
                },
                onError: () => {
                    showToast('Gagal memproses check-out sekaligus.', 'error');
                },
            },
        );
    }
}

function openClearAllModal() {
    clearScope.value =
        filterRoom.value !== 'all'
            ? (filterRoom.value as 'referensi' | 'tik')
            : 'all';
    showClearAllModal.value = true;
}

function confirmClearAll() {
    isClearingLogs.value = true;
    router.post(
        '/guest-logs/clear-all',
        {
            room_slug: clearScope.value !== 'all' ? clearScope.value : null,
        },
        {
            preserveScroll: true,
            onSuccess: () => {
                showClearAllModal.value = false;
                if (clearScope.value === 'all') {
                    localGuestLogs.value = [];
                } else {
                    localGuestLogs.value = localGuestLogs.value.filter(
                        (l) => l.room_slug !== clearScope.value,
                    );
                }
                showToast(
                    'Seluruh data responden kunjungan berhasil dikosongkan (clear).',
                    'success',
                );
            },
            onError: () => {
                showToast(
                    'Gagal mengosongkan data responden kunjungan.',
                    'error',
                );
            },
            onFinish: () => {
                isClearingLogs.value = false;
            },
        },
    );
}

// Admin Login form simulation
const adminLoginData = ref({
    email: 'pustakawan@perpusda.subang.go.id',
    password: 'subangjawara',
    unit: 'all',
});

function handleAdminLogin() {
    filterRoom.value = adminLoginData.value.unit;
    currentMode.value = 'admin';
    showToast(
        'Login berhasil! Selamat bertugas di Perpusda Subang.',
        'success',
    );
}

function openGuestForm(roomSlug?: 'referensi' | 'tik') {
    if (roomSlug) {
        selectRoom(roomSlug);
    }
    portalTab.value = 'guest';
    currentMode.value = 'form';
    portalForm.entry_method = 'qr_scan';
    portalForm.room_slug = selectedRoomSlug.value;
    if (!portalForm.purpose) {
        const purposes = getPurposesForRoom(selectedRoomSlug.value);
        if (purposes.length > 0) {
            portalForm.purpose = purposes[0];
        }
    }
    if (typeof window !== 'undefined') {
        window.scrollTo({ top: 0, behavior: 'smooth' });
    }
    nextTick(() => {
        setTimeout(() => {
            const nameInput = document.getElementById(
                'portal-visitor-name',
            ) as HTMLInputElement;
            if (nameInput) {
                nameInput.focus();
            }
        }, 200);
    });
}

function openAdminPortal() {
    portalTab.value = 'admin';
    currentMode.value = 'form';
    if (typeof window !== 'undefined') {
        window.scrollTo({ top: 0, behavior: 'smooth' });
    }
}

function backToPortal() {
    currentMode.value = 'portal';
    if (typeof window !== 'undefined') {
        window.scrollTo({ top: 0, behavior: 'smooth' });
    }
}

function getPurposesForRoom(slug: string): string[] {
    const r = props.rooms?.find((item) => item.slug === slug);
    if (r && r.purposes && r.purposes.length > 0) {
        return r.purposes.map((p) => p.purpose_name);
    }
    return defaultPurposes[slug] || defaultPurposes.referensi;
}

// Room Selection Handlers
function selectRoom(slug: string) {
    selectedRoomSlug.value = slug;
    portalForm.room_slug = slug;

    const purposes = getPurposesForRoom(slug);
    if (purposes.length > 0) {
        portalForm.purpose = purposes[0];
    }
}

function testScanAndFill(slug: string) {
    openGuestForm(slug as 'referensi' | 'tik');
    showToast(
        `Scan QR Berhasil! Form Buku Tamu ${slug === 'referensi' ? 'Ruangan Referensi' : 'Ruangan TIK'} langsung siap diisi data diri.`,
        'success',
    );
}

async function copyQrLink(roomSlug: string) {
    const fullUrl = getRoomQrUrl(roomSlug);
    try {
        if (typeof navigator !== 'undefined' && navigator.clipboard) {
            await navigator.clipboard.writeText(fullUrl);
            showToast(
                `Tautan QR Code ${roomSlug === 'referensi' ? 'Ruangan Referensi' : 'Ruangan TIK'} berhasil disalin!`,
                'success',
            );
        } else {
            prompt('Salin tautan ini untuk dibuka di HP:', fullUrl);
        }
    } catch {
        prompt('Salin tautan ini untuk dibuka di HP:', fullUrl);
    }
}

// Submitting Portal Form
function submitPortalCheckin() {
    portalForm.room_slug = selectedRoomSlug.value;
    if (!portalForm.purpose && currentRoomPurposes.value.length > 0) {
        portalForm.purpose = currentRoomPurposes.value[0];
    }

    portalForm.post('/guest-logs', {
        preserveScroll: true,
        onSuccess: (page) => {
            const receipt = (page as any).flash?.lastReceipt;
            if (receipt) {
                latestReceipt.value = receipt;
            } else {
                latestReceipt.value = {
                    log_code: `SUB-${new Date().getFullYear()}-${String(props.guestLogs.length + 1).padStart(3, '0')}`,
                    name: portalForm.visitor_name,
                    room_name:
                        selectedRoomSlug.value === 'referensi'
                            ? 'Ruangan Referensi'
                            : 'Ruangan TIK',
                    category: portalForm.category,
                    origin: portalForm.institution_or_district,
                    purpose: portalForm.purpose,
                    check_in_time:
                        new Date().toLocaleTimeString('id-ID', {
                            hour: '2-digit',
                            minute: '2-digit',
                        }) + ' WIB',
                };
            }
            showPortalReceipt.value = true;
            showToast(
                `Selamat datang ${portalForm.visitor_name}! Check-in berhasil tercatat.`,
                'success',
            );
            portalForm.reset(
                'visitor_name',
                'member_number',
                'phone_number',
                'institution_or_district',
            );
        },
        onError: () => {
            const firstError = Object.values(portalForm.errors)[0];
            showToast(
                firstError ||
                    'Gagal menyimpan data kunjungan. Periksa kembali isian Anda.',
                'error',
            );
        },
    });
}

// Submitting Manual Entry by Admin
function submitManualEntry() {
    manualForm.post('/guest-logs', {
        preserveScroll: true,
        onSuccess: () => {
            showToast(
                `Data tamu manual ${manualForm.visitor_name} berhasil ditambahkan.`,
                'success',
            );
            showManualModal.value = false;
            manualForm.reset();
        },
        onError: () => {
            const firstError = Object.values(manualForm.errors)[0];
            showToast(
                firstError ||
                    'Gagal menambahkan data tamu manual. Periksa kembali isian Anda.',
                'error',
            );
        },
    });
}

// Checkout visitor
function handleCheckout(logId: number, visitorName: string) {
    router.post(
        `/guest-logs/${logId}/checkout`,
        {},
        {
            preserveScroll: true,
            onSuccess: () => {
                showToast(`Pengunjung ${visitorName} telah check-out.`, 'info');
                const now = new Date();
                const hh = String(now.getHours()).padStart(2, '0');
                const mm = String(now.getMinutes()).padStart(2, '0');
                const found = localGuestLogs.value.find((l) => l.id === logId);
                if (found) {
                    found.check_out = `${hh}:${mm}`;
                    found.is_active = false;
                }
                if (latestReceipt.value && latestReceipt.value.id === logId) {
                    latestReceipt.value.checked_out = true;
                }
            },
        },
    );
}

// QR Code Canvas refs & generator
const qrRefCanvas = ref<HTMLCanvasElement | null>(null);
const qrTikCanvas = ref<HTMLCanvasElement | null>(null);
const qrRefDataUrl = ref<string>('');
const qrTikDataUrl = ref<string>('');
const showQrModal = ref(false);
const activeModalRoom = ref<'referensi' | 'tik'>('referensi');

function openQrModal(roomSlug: 'referensi' | 'tik' = 'referensi') {
    activeModalRoom.value = roomSlug;
    showQrModal.value = true;
    generateQRCodes();
}

async function generateQRCodes() {
    const urlRef = getRoomQrUrl('referensi');
    const urlTik = getRoomQrUrl('tik');

    try {
        // Generate high resolution pure black-and-white QR Code Data URLs (best for scanning with mobile cameras)
        qrRefDataUrl.value = await QRCode.toDataURL(urlRef, {
            width: 320,
            margin: 2,
            errorCorrectionLevel: 'M',
            color: { dark: '#000000', light: '#ffffff' },
        });

        qrTikDataUrl.value = await QRCode.toDataURL(urlTik, {
            width: 320,
            margin: 2,
            errorCorrectionLevel: 'M',
            color: { dark: '#000000', light: '#ffffff' },
        });
    } catch (err) {
        console.error('Gagal generate QR Code DataURL:', err);
    }

    await nextTick();

    if (qrRefCanvas.value) {
        try {
            await QRCode.toCanvas(qrRefCanvas.value, urlRef, {
                width: 210,
                margin: 2,
                errorCorrectionLevel: 'M',
                color: { dark: '#000000', light: '#ffffff' },
            });
        } catch (e) {
            console.error('Error drawing qrRefCanvas:', e);
        }
    }

    if (qrTikCanvas.value) {
        try {
            await QRCode.toCanvas(qrTikCanvas.value, urlTik, {
                width: 210,
                margin: 2,
                errorCorrectionLevel: 'M',
                color: { dark: '#000000', light: '#ffffff' },
            });
        } catch (e) {
            console.error('Error drawing qrTikCanvas:', e);
        }
    }
}

// Charts Instances
const hourlyChartCanvas = ref<HTMLCanvasElement | null>(null);
const categoryChartCanvas = ref<HTMLCanvasElement | null>(null);
let hourlyChartInst: Chart | null = null;
let categoryChartInst: Chart | null = null;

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
                    label: 'Ruangan Referensi',
                    data: props.hourlyRef || [2, 4, 5, 3, 2, 4, 3, 1],
                    backgroundColor: '#2563eb',
                    borderRadius: 6,
                },
                {
                    label: 'Ruangan TIK',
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

function printQRCode(
    roomName: string,
    roomSlug: string,
    roomCode: string,
    themeColor: string = '#0f4c81',
) {
    let qrDataUrl =
        roomSlug === 'referensi' ? qrRefDataUrl.value : qrTikDataUrl.value;
    if (!qrDataUrl) {
        const canvas =
            roomSlug === 'referensi' ? qrRefCanvas.value : qrTikCanvas.value;
        if (canvas) {
            try {
                qrDataUrl = canvas.toDataURL('image/png');
            } catch (e) {
                console.error(e);
            }
        }
    }

    if (!qrDataUrl) {
        showToast(
            'QR Code sedang disiapkan, silakan klik tombol cetak sekali lagi.',
            'info',
        );
        generateQRCodes();
        return;
    }

    const targetUrl = getRoomQrUrl(roomSlug);

    const printWin = window.open('', '_blank', 'width=850,height=950');
    if (!printWin) {
        showToast(
            'Harap izinkan popup di browser Anda untuk mencetak poster QR.',
            'error',
        );
        return;
    }

    const roomDesc =
        roomSlug === 'referensi'
            ? 'Layanan Koleksi Khusus, Riset, Skripsi, Naskah Kuno & Arsip Daerah'
            : 'Layanan Komputer, Akses Internet Gratis, E-Book iSubang & Literasi Digital';

    const htmlContent = `<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Poster Cetak QR Code - ${roomName} | Perpusda Subang</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
    <style>
        @page {
            size: A4 portrait;
            margin: 12mm 15mm;
        }
        * {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
        }
        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            color: #0f172a;
            background: #ffffff;
            -webkit-print-color-adjust: exact !important;
            print-color-adjust: exact !important;
        }
        .poster-container {
            border: 4px solid ${themeColor};
            border-radius: 24px;
            padding: 28px 32px;
            text-align: center;
            max-width: 680px;
            margin: 0 auto;
            position: relative;
            background: #ffffff;
        }
        .header-kop {
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 16px;
            padding-bottom: 14px;
            border-bottom: 3px double ${themeColor};
            margin-bottom: 22px;
        }
        .kop-icon {
            width: 58px;
            height: 58px;
            border-radius: 14px;
            background: ${themeColor};
            color: #ffffff;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 26px;
        }
        .kop-text h2 {
            font-size: 16px;
            font-weight: 800;
            letter-spacing: 0.5px;
            color: #092d4d;
            text-transform: uppercase;
        }
        .kop-text h3 {
            font-size: 13px;
            font-weight: 700;
            color: #1e293b;
        }
        .kop-text p {
            font-size: 10px;
            color: #64748b;
            margin-top: 2px;
        }
        .badge-system {
            display: inline-block;
            background: #f1f5f9;
            color: #334155;
            padding: 4px 16px;
            border-radius: 20px;
            font-size: 11px;
            font-weight: 700;
            letter-spacing: 1px;
            text-transform: uppercase;
            margin-bottom: 8px;
            border: 1px solid #cbd5e1;
        }
        .room-title {
            font-size: 32px;
            font-weight: 900;
            color: ${themeColor};
            letter-spacing: -0.5px;
            margin-bottom: 6px;
            text-transform: uppercase;
        }
        .room-code {
            display: inline-block;
            background: ${themeColor};
            color: #ffffff;
            padding: 4px 18px;
            border-radius: 12px;
            font-size: 12px;
            font-weight: 800;
            letter-spacing: 1px;
            margin-bottom: 10px;
        }
        .room-desc {
            font-size: 12px;
            color: #475569;
            max-width: 480px;
            margin: 0 auto 18px;
            line-height: 1.4;
        }
        .qr-card {
            display: inline-block;
            background: #ffffff;
            border: 3px solid ${themeColor};
            border-radius: 20px;
            padding: 16px;
            box-shadow: 0 10px 25px -5px rgba(0,0,0,0.08);
            margin-bottom: 12px;
        }
        .qr-card img {
            width: 250px;
            height: 250px;
            display: block;
        }
        .qr-url {
            font-family: monospace;
            font-size: 11px;
            color: #475569;
            background: #f8fafc;
            border: 1px solid #e2e8f0;
            padding: 5px 14px;
            border-radius: 8px;
            display: inline-block;
            margin-bottom: 22px;
            font-weight: 600;
        }
        .steps-box {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 12px;
            text-align: left;
            margin-bottom: 22px;
            background: #f8fafc;
            border: 1px solid #e2e8f0;
            border-radius: 16px;
            padding: 14px;
        }
        .step-item {
            display: flex;
            align-items: flex-start;
            gap: 8px;
        }
        .step-num {
            width: 22px;
            height: 22px;
            border-radius: 50%;
            background: ${themeColor};
            color: #ffffff;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 11px;
            font-weight: 800;
            flex-shrink: 0;
        }
        .step-text h4 {
            font-size: 11px;
            font-weight: 700;
            color: #0f172a;
        }
        .step-text p {
            font-size: 9.5px;
            color: #64748b;
            line-height: 1.3;
            margin-top: 1px;
        }
        .poster-footer {
            border-top: 1px dashed #cbd5e1;
            padding-top: 14px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            font-size: 11px;
            color: #64748b;
            font-weight: 600;
        }
        .no-print {
            text-align: center;
            margin: 20px 0;
        }
        .btn-print {
            background: ${themeColor};
            color: #ffffff;
            border: none;
            padding: 10px 24px;
            font-size: 13px;
            font-weight: 700;
            border-radius: 10px;
            cursor: pointer;
            box-shadow: 0 4px 12px rgba(0,0,0,0.15);
        }
        @media print {
            .no-print { display: none !important; }
            .poster-container { border-width: 3px; }
        }
    </style>
</head>
<body>
    <div class="no-print">
        <button class="btn-print" onclick="window.print()">
            <i class="fa-solid fa-print"></i> Cetak Poster Sekarang (A4 / A5)
        </button>
    </div>

    <div class="poster-container">
        <div class="header-kop">
            <div class="kop-icon" style="background: transparent; border: 2px solid ${themeColor}; padding: 4px; display: flex; align-items: center; justify-content: center;">
                <img src="/images/logo-perpusda.png" alt="Logo Perpusda Subang" style="width: 100%; height: 100%; object-fit: contain;">
            </div>
            <div class="kop-text">
                <h2>Pemerintah Kabupaten Subang</h2>
                <h3>Dinas Perpustakaan dan Kearsipan Daerah</h3>
                <p>Jl. Aipda KS Tubun No. 2, Cigadung, Kec. Subang, Kabupaten Subang - Jawa Barat</p>
            </div>
        </div>

        <span class="badge-system">Sistem Buku Tamu Digital • SIM-TAMU QR</span>
        <h1 class="room-title">${roomName}</h1>
        <div><span class="room-code">KODE RUANGAN: ${roomCode}</span></div>
        <p class="room-desc">${roomDesc}</p>

        <div class="qr-card">
            <img src="${qrDataUrl}" alt="QR Code ${roomName}">
        </div>
        <br>
        <span class="qr-url">${targetUrl}</span>

        <div class="steps-box">
            <div class="step-item">
                <div class="step-num">1</div>
                <div class="step-text">
                    <h4>Buka Kamera</h4>
                    <p>Arahkan kamera HP ke QR Code di atas</p>
                </div>
            </div>
            <div class="step-item">
                <div class="step-num">2</div>
                <div class="step-text">
                    <h4>Buka Formulir</h4>
                    <p>Ketuk notifikasi / tautan buku tamu yang muncul</p>
                </div>
            </div>
            <div class="step-item">
                <div class="step-num">3</div>
                <div class="step-text">
                    <h4>Check-In</h4>
                    <p>Lengkapi data kunjungan lalu klik Simpan</p>
                </div>
            </div>
        </div>

        <div class="poster-footer">
            <span>SUBANG JAWARA JAYA</span>
            <span>Perpustakaan Untuk Semua • Literasi Mencerdaskan</span>
        </div>
    </div>

    ${'<'}script>
        window.onload = function() {
            setTimeout(function() {
                window.print();
            }, 350);
        };
    ${'<'}/script>
</body>
</html>`;

    printWin.document.open();
    printWin.document.write(htmlContent);
    printWin.document.close();
}

watch(
    () => currentMode.value,
    (mode) => {
        if (mode === 'admin') {
            nextTick(() => {
                renderCharts();
                generateQRCodes();
            });
        }
    },
);

watch(
    () => adminTab.value,
    (tab) => {
        if (tab === 'dashboard') {
            nextTick(() => renderCharts());
        } else if (tab === 'qrcodes') {
            nextTick(() => generateQRCodes());
        }
    },
);

watch(qrTargetMode, (val) => {
    if (typeof window !== 'undefined') {
        localStorage.setItem('simtamu_qr_target_mode', val);
    }
});
watch(googleFormUrl, (val) => {
    if (typeof window !== 'undefined') {
        localStorage.setItem('simtamu_gform_url', val);
    }
});
watch(googleFormRefUrl, (val) => {
    if (typeof window !== 'undefined') {
        localStorage.setItem('simtamu_gform_ref_url', val);
    }
});
watch(googleFormTikUrl, (val) => {
    if (typeof window !== 'undefined') {
        localStorage.setItem('simtamu_gform_tik_url', val);
    }
});

watch(
    () => [
        qrTargetMode.value,
        googleFormUrl.value,
        googleFormRefUrl.value,
        googleFormTikUrl.value,
        customQrBaseUrl.value,
    ],
    () => {
        generateQRCodes();
    },
    { deep: true },
);

onMounted(() => {
    updateClock();
    timerInterval = setInterval(updateClock, 1000);

    // Generate QR codes upfront so they are immediately available for scan & print
    generateQRCodes();

    const slugToUse =
        queryRoomParam &&
        (queryRoomParam === 'referensi' || queryRoomParam === 'tik')
            ? queryRoomParam
            : props.initialRoom || 'referensi';

    selectRoom(slugToUse);

    if (isScanned) {
        portalTab.value = 'guest';
        currentMode.value = 'form';
        portalForm.entry_method = 'qr_scan';
        portalForm.room_slug = slugToUse;
        showToast(
            `Scan QR Terdeteksi! Anda berada di formulir Ruangan ${slugToUse === 'referensi' ? 'Referensi' : 'TIK'}. Silakan isi data kunjungan Anda!`,
            'success',
        );
        nextTick(() => {
            setTimeout(() => {
                const nameInput = document.getElementById(
                    'portal-visitor-name',
                ) as HTMLInputElement;
                if (nameInput) {
                    nameInput.focus();
                }
            }, 250);
        });
    }

    manualForm.purpose = getPurposesForRoom(manualForm.room_slug)[0] || '';

    if (currentMode.value === 'admin') {
        nextTick(() => {
            renderCharts();
            generateQRCodes();
        });
    }

    // Auto-sync polling every 12 seconds for real-time Google Form responses (admin portal only)
    autoSyncInterval = setInterval(() => {
        if (autoSyncEnabled.value && currentMode.value === 'admin') {
            runAutoSync(false);
        }
    }, 12000);
});

onUnmounted(() => {
    if (timerInterval) clearInterval(timerInterval);
    if (autoSyncInterval) clearInterval(autoSyncInterval);
    if (hourlyChartInst) hourlyChartInst.destroy();
    if (categoryChartInst) categoryChartInst.destroy();
});
</script>

<template>
    <Head title="SIM-TAMU QR | Dinas Perpustakaan Daerah Kabupaten Subang">
        <link rel="icon" href="/favicon.ico" sizes="any" />
        <link rel="icon" href="/favicon.svg" type="image/svg+xml" />
        <link
            rel="icon"
            type="image/png"
            sizes="32x32"
            href="/favicon-32x32.png"
        />
        <link
            rel="icon"
            type="image/png"
            sizes="192x192"
            href="/android-chrome-192x192.png"
        />
        <link rel="apple-touch-icon" href="/apple-touch-icon.png" />
        <link
            rel="stylesheet"
            href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css"
        />
    </Head>

    <div
        class="min-h-screen font-sans text-slate-800 antialiased selection:bg-blue-600 selection:text-white"
    >
        <!-- TOP NAVBAR ELEGAN INSTANSI PEMERINTAH (RAPI, SIMETRIS & RESPONSIF) -->
        <header
            class="sticky top-0 z-50 border-b border-white/15 bg-slate-950/90 text-white shadow-xl backdrop-blur-xl"
        >
            <!-- Pita Garis Warna Subang Jawara Jaya di Atas Navbar -->
            <div
                class="h-1 w-full bg-gradient-to-r from-emerald-400 via-teal-500 to-blue-600"
            ></div>

            <div
                class="mx-auto w-full max-w-[1920px] px-4 sm:px-6 lg:px-8 2xl:px-10"
            >
                <div class="flex h-16 items-center justify-between gap-4">
                    <!-- Brand Identitas Perpusda Subang (Kiri - Clickable Home Link) -->
                    <button
                        type="button"
                        @click="backToPortal"
                        class="group flex min-w-0 cursor-pointer items-center gap-3 text-left transition hover:opacity-95 focus:outline-none"
                        title="SIM-TAMU QR Perpusda Subang - Kembali ke Beranda"
                    >
                        <div
                            class="flex h-11 w-11 shrink-0 items-center justify-center rounded-2xl bg-white/10 p-1.5 shadow-md ring-1 ring-white/20 backdrop-blur-md transition-all duration-300 group-hover:scale-105 group-hover:bg-white/15 group-hover:ring-emerald-400/50"
                        >
                            <img
                                src="/images/logo-perpusda.png"
                                alt="Logo Perpusda Subang"
                                class="h-full w-full object-contain drop-shadow"
                            />
                        </div>
                        <div class="min-w-0">
                            <div class="flex flex-wrap items-center gap-2">
                                <span
                                    class="font-display text-xs font-extrabold tracking-tight text-white transition-colors group-hover:text-emerald-300 sm:text-sm md:text-base"
                                >
                                    SIM-TAMU QR PERPUSDA SUBANG
                                </span>
                                <span
                                    class="inline-flex items-center rounded-full border border-emerald-400/40 bg-emerald-500/20 px-2 py-0.5 text-[9px] font-bold tracking-wider text-emerald-300 uppercase sm:text-[10px]"
                                >
                                    Jawara Jaya
                                </span>
                            </div>
                            <p
                                class="truncate text-[10px] text-slate-300 sm:text-[11px]"
                            >
                                Dinas Perpustakaan dan Kearsipan Daerah
                                Kabupaten Subang
                            </p>
                        </div>
                    </button>

                    <!-- Informasi Waktu & Akses Petugas (Kanan) -->
                    <div class="flex shrink-0 items-center gap-2.5 sm:gap-3">
                        <!-- Status Layanan Buka -->
                        <div
                            class="hidden items-center gap-1.5 rounded-lg border border-emerald-500/30 bg-emerald-500/15 px-2.5 py-1 text-[11px] font-semibold text-emerald-300 lg:inline-flex"
                        >
                            <span
                                class="h-2 w-2 animate-pulse rounded-full bg-emerald-400"
                            ></span>
                            <span>Layanan Buka (08.00 - 16.00)</span>
                        </div>

                        <!-- Widget Jam Digital WIB -->
                        <div
                            class="hidden h-9 items-center gap-2 rounded-xl border border-white/15 bg-white/10 px-3 text-xs backdrop-blur-md sm:flex"
                        >
                            <i class="fa-regular fa-clock text-emerald-300"></i>
                            <span
                                class="font-mono font-bold tracking-wide text-emerald-300"
                                >{{ liveTime || '09:41:00 WIB' }}</span
                            >
                            <span class="hidden text-slate-300 xl:inline"
                                >| {{ liveDate }}</span
                            >
                        </div>

                        <!-- Tombol Navigasi Halaman & Akses Petugas -->
                        <div class="flex items-center gap-2">
                            <template v-if="currentMode === 'portal'">
                                <!-- Tombol Tunggal Portal Petugas (Elegan & Berkelas di Header Atas) -->
                                <button
                                    type="button"
                                    @click="openAdminPortal"
                                    class="group relative inline-flex h-9 items-center gap-2 rounded-full border border-emerald-400/45 bg-gradient-to-r from-emerald-500/20 via-teal-500/20 to-blue-500/20 pr-3.5 pl-2 text-xs font-bold text-white shadow-md shadow-slate-950/40 backdrop-blur-md transition-all duration-300 hover:scale-[1.03] hover:border-emerald-300 hover:bg-emerald-500/30 hover:shadow-emerald-500/25 active:scale-95 sm:h-10 sm:px-4"
                                    title="Portal Khusus Pustakawan & Pengelola Perpusda"
                                >
                                    <span
                                        class="flex h-6 w-6 items-center justify-center rounded-full bg-emerald-400/25 text-emerald-300 ring-1 ring-emerald-400/40 transition-colors group-hover:bg-emerald-400 group-hover:text-slate-950"
                                    >
                                        <i
                                            class="fa-solid fa-shield-halved text-[11px]"
                                        ></i>
                                    </span>
                                    <span class="font-display tracking-wide"
                                        >Portal Petugas</span
                                    >
                                    <i
                                        class="fa-solid fa-arrow-right hidden text-[10px] text-emerald-300/80 transition-transform group-hover:translate-x-0.5 group-hover:text-white sm:inline"
                                    ></i>
                                </button>
                            </template>
                            <template v-else>
                                <button
                                    type="button"
                                    @click="backToPortal"
                                    class="group flex h-9 items-center gap-2 rounded-full border border-white/20 bg-gradient-to-r from-blue-600 to-indigo-600 px-4 text-xs font-bold text-white shadow-md transition-all duration-300 hover:scale-[1.02] hover:from-blue-500 hover:to-indigo-500 active:scale-95 sm:h-10"
                                    title="Kembali ke Halaman Awal"
                                >
                                    <i
                                        class="fa-solid fa-arrow-left transition-transform group-hover:-translate-x-0.5"
                                    ></i>
                                    <span>Halaman Utama</span>
                                </button>
                            </template>
                        </div>
                    </div>
                </div>
            </div>
        </header>

        <!-- TOAST NOTIFICATION CONTAINER -->
        <div
            class="pointer-events-none fixed right-5 bottom-5 z-50 flex flex-col gap-2"
        >
            <div
                v-for="toast in toasts"
                :key="toast.id"
                class="pointer-events-auto flex items-center gap-3 rounded-2xl border-l-4 bg-slate-900/95 px-5 py-3.5 text-xs font-semibold text-white shadow-2xl backdrop-blur-md transition-all duration-300"
                :class="
                    toast.type === 'success'
                        ? 'border-emerald-500'
                        : 'border-blue-500'
                "
            >
                <i
                    :class="[
                        'fa-solid text-base',
                        toast.type === 'success'
                            ? 'fa-circle-check text-emerald-400'
                            : 'fa-circle-info text-blue-400',
                    ]"
                ></i>
                <span>{{ toast.message }}</span>
            </div>
        </div>

        <!-- ===================================================================== -->
        <!-- VIEW 0: HALAMAN AWAL MASUK WEB (HERO PENUH DENGAN BACKGROUND GEDUNG)   -->
        <!-- ===================================================================== -->
        <section
            v-if="currentMode === 'portal'"
            class="relative flex flex-col justify-between overflow-hidden"
        >
            <!-- Background Foto Gedung Perpusda Subang Fullscreen Realistis & Jernih -->
            <div class="pointer-events-none fixed inset-0 z-0">
                <img
                    src="/images/gedung-perpusda.jpg"
                    alt="Gedung Perpustakaan Daerah Kabupaten Subang"
                    class="h-full w-full object-cover object-center transition-all duration-700"
                />
                <!-- Overlay Gradien Lembut (Foto Gedung Tetap Jelas & Kontras Teks Tajam) -->
                <div
                    class="absolute inset-0 bg-gradient-to-b from-slate-950/85 via-slate-950/50 to-slate-950/80"
                ></div>
                <div
                    class="absolute inset-0 bg-gradient-to-r from-slate-950/70 via-transparent to-slate-950/70"
                ></div>
            </div>

            <!-- BAGIAN 1: TAMPILAN AWAL MASUK WEB (HERO LANDING LENGKAP & MEWAH) -->
            <div
                class="relative z-10 flex min-h-[calc(100vh-65px)] flex-col justify-between px-4 py-8 sm:px-6 sm:py-12 lg:px-8"
            >
                <div
                    class="mx-auto my-auto w-full max-w-5xl space-y-6 text-center sm:space-y-8"
                >
                    <!-- Badge Identitas Resmi Pemerintah Daerah -->
                    <div
                        class="inline-flex flex-wrap items-center justify-center gap-2.5 rounded-full border border-white/20 bg-slate-900/60 px-4 py-2 text-xs font-semibold text-white shadow-xl backdrop-blur-md"
                    >
                        <img
                            src="/images/logo-perpusda.png"
                            alt="Logo Perpusda Subang"
                            class="h-4.5 w-4.5 object-contain"
                        />
                        <span
                            class="font-bold tracking-wide text-emerald-300 uppercase"
                            >Pemerintah Kabupaten Subang</span
                        >
                        <span class="text-white/40">•</span>
                        <span>Dinas Perpustakaan & Kearsipan Daerah</span>
                    </div>

                    <!-- Judul Besar Hero Tampilan Awal -->
                    <div class="space-y-3">
                        <p
                            class="text-xs font-extrabold tracking-widest text-emerald-400 uppercase sm:text-sm"
                        >
                            Selamat Datang di Gedung Baru
                        </p>
                        <h1
                            class="font-display text-3xl leading-tight font-extrabold tracking-tight text-white drop-shadow-lg sm:text-5xl lg:text-6xl"
                        >
                            Perpustakaan Daerah <br class="hidden sm:inline" />
                            <span
                                class="bg-gradient-to-r from-emerald-300 via-teal-200 to-cyan-300 bg-clip-text text-transparent"
                            >
                                Kabupaten Subang
                            </span>
                        </h1>
                        <p
                            class="mx-auto max-w-3xl text-sm leading-relaxed text-slate-100 drop-shadow sm:text-base lg:text-lg"
                        >
                            Pusat layanan informasi, literasi, riset daerah, dan
                            transformasi digital berbasis inklusi sosial
                            masyarakat Kabupaten Subang. Silakan isi buku tamu
                            digital untuk mengakses Ruangan Referensi dan
                            Ruangan TIK.
                        </p>
                    </div>

                    <!-- 3 Kartu Fasilitas Utama Unggulan -->
                    <div
                        class="mx-auto grid max-w-4xl grid-cols-1 gap-3.5 pt-2 text-left sm:grid-cols-3"
                    >
                        <div
                            class="rounded-2xl border border-white/20 bg-slate-900/65 p-4.5 shadow-xl backdrop-blur-md transition-all duration-300 hover:-translate-y-1 hover:border-blue-400/50"
                        >
                            <div
                                class="mb-2 flex items-center gap-2 text-xs font-bold text-blue-300"
                            >
                                <div
                                    class="flex h-8 w-8 items-center justify-center rounded-xl bg-blue-400/20 text-blue-300"
                                >
                                    <i
                                        class="fa-solid fa-book-open-reader text-sm"
                                    ></i>
                                </div>
                                <span>RUANG REFERENSI</span>
                            </div>
                            <p class="text-xs leading-relaxed text-slate-200">
                                Koleksi literatur khusus, karya ilmiah skripsi,
                                arsip naskah kuno & deposit daerah.
                            </p>
                        </div>

                        <div
                            class="rounded-2xl border border-white/20 bg-slate-900/65 p-4.5 shadow-xl backdrop-blur-md transition-all duration-300 hover:-translate-y-1 hover:border-emerald-400/50"
                        >
                            <div
                                class="mb-2 flex items-center gap-2 text-xs font-bold text-emerald-300"
                            >
                                <div
                                    class="flex h-8 w-8 items-center justify-center rounded-xl bg-emerald-400/20 text-emerald-300"
                                >
                                    <i class="fa-solid fa-computer text-sm"></i>
                                </div>
                                <span>RUANGAN TIK</span>
                            </div>
                            <p class="text-xs leading-relaxed text-slate-200">
                                Komputer penelusuran, internet cepat gratis,
                                e-book iSubang & literasi digital.
                            </p>
                        </div>

                        <div
                            class="rounded-2xl border border-white/20 bg-slate-900/65 p-4.5 shadow-xl backdrop-blur-md transition-all duration-300 hover:-translate-y-1 hover:border-cyan-400/50"
                        >
                            <div
                                class="mb-2 flex items-center gap-2 text-xs font-bold text-cyan-300"
                            >
                                <div
                                    class="flex h-8 w-8 items-center justify-center rounded-xl bg-cyan-400/20 text-cyan-300"
                                >
                                    <i class="fa-solid fa-clock text-sm"></i>
                                </div>
                                <span>JAM OPERASIONAL</span>
                            </div>
                            <p class="text-xs leading-relaxed text-slate-200">
                                Senin – Sabtu <br /><strong class="text-white"
                                    >08.00 – 16.00 WIB</strong
                                >
                                (Layanan Terpadu)
                            </p>
                        </div>
                    </div>

                    <!-- Tombol Aksi Utama (Call-to-Action) Pemustaka -->
                    <div class="space-y-4 pt-2">
                        <!-- Baris Aksi Utama: Buku Tamu Digital, Scan QR, & Google Form -->
                        <div
                            class="flex flex-col flex-wrap items-center justify-center gap-3 sm:flex-row sm:gap-3"
                        >
                            <button
                                type="button"
                                @click="openGuestForm()"
                                class="group font-display relative flex w-full items-center justify-center gap-3 rounded-2xl bg-gradient-to-r from-emerald-500 via-teal-500 to-emerald-600 px-7 py-4 text-sm font-extrabold text-white shadow-xl ring-1 shadow-emerald-950/70 ring-white/25 transition-all duration-300 hover:scale-[1.03] hover:from-emerald-400 hover:to-teal-500 hover:shadow-emerald-500/40 active:scale-95 sm:w-auto"
                            >
                                <span
                                    class="flex h-7 w-7 items-center justify-center rounded-xl bg-white/20 text-white shadow-inner transition-transform group-hover:scale-110"
                                >
                                    <i
                                        class="fa-solid fa-pen-to-square text-sm"
                                    ></i>
                                </span>
                                <span class="tracking-wide"
                                    >ISI BUKU TAMU DIGITAL</span
                                >
                                <i
                                    class="fa-solid fa-arrow-right text-xs transition-transform group-hover:translate-x-1"
                                ></i>
                            </button>

                            <button
                                type="button"
                                @click="openQrModal('referensi')"
                                class="group font-display flex w-full items-center justify-center gap-2.5 rounded-2xl border border-cyan-400/40 bg-slate-900/80 px-5 py-4 text-xs font-extrabold text-white shadow-xl backdrop-blur-md transition-all duration-300 hover:scale-[1.02] hover:border-cyan-300 hover:bg-cyan-950/80 hover:shadow-cyan-500/20 active:scale-95 sm:w-auto sm:text-sm"
                                title="Tampilkan Gambar QR Code Ruangan untuk di-scan dengan HP"
                            >
                                <i
                                    class="fa-solid fa-qrcode text-base text-cyan-300 transition-transform group-hover:scale-110"
                                ></i>
                                <span>SCAN QR CODE</span>
                            </button>

                            <a
                                :href="googleFormUrl"
                                target="_blank"
                                class="group font-display flex w-full items-center justify-center gap-2.5 rounded-2xl border border-white/20 bg-slate-900/80 px-5 py-4 text-xs font-extrabold text-white shadow-xl backdrop-blur-md transition-all duration-300 hover:scale-[1.02] hover:border-emerald-300 hover:bg-slate-800 active:scale-95 sm:w-auto sm:text-sm"
                                title="Buka Google Formulir Resmi Pemustaka"
                            >
                                <i
                                    class="fa-brands fa-google text-base text-emerald-300 transition-transform group-hover:scale-110"
                                ></i>
                                <span>GOOGLE FORMULIR</span>
                                <i
                                    class="fa-solid fa-arrow-up-right-from-square text-[11px] text-emerald-300/80"
                                ></i>
                            </a>
                        </div>

                        <!-- Baris Pintasan Cepat Pilih Ruangan Langsung -->
                        <div
                            class="inline-flex flex-wrap items-center justify-center gap-2 rounded-2xl border border-white/15 bg-slate-950/60 p-2 shadow-lg backdrop-blur-md"
                        >
                            <span
                                class="flex items-center gap-1.5 px-2 text-[11px] font-semibold text-slate-300"
                            >
                                <i
                                    class="fa-solid fa-door-open text-emerald-400"
                                ></i>
                                <span>Pilihan Ruangan:</span>
                            </span>

                            <button
                                type="button"
                                @click="openGuestForm('referensi')"
                                class="group flex items-center gap-2 rounded-xl border border-blue-400/30 bg-blue-950/60 px-3.5 py-2 text-xs font-bold text-blue-200 transition-all duration-200 hover:border-blue-300 hover:bg-blue-900/90 hover:text-white active:scale-95"
                            >
                                <i
                                    class="fa-solid fa-book-open-reader text-blue-300 transition-transform group-hover:scale-110"
                                ></i>
                                <span>Ruang Referensi</span>
                            </button>

                            <button
                                type="button"
                                @click="openGuestForm('tik')"
                                class="group flex items-center gap-2 rounded-xl border border-emerald-400/30 bg-emerald-950/60 px-3.5 py-2 text-xs font-bold text-emerald-200 transition-all duration-200 hover:border-emerald-300 hover:bg-emerald-900/90 hover:text-white active:scale-95"
                            >
                                <i
                                    class="fa-solid fa-computer text-emerald-300 transition-transform group-hover:scale-110"
                                ></i>
                                <span>Ruangan TIK</span>
                            </button>
                        </div>
                    </div>
                </div>

                <!-- Footer Tampilan Awal: Identitas & Lokasi -->
                <div
                    class="mx-auto flex w-full max-w-5xl flex-col items-center justify-between gap-3 border-t border-white/15 pt-5 text-xs text-slate-200 sm:flex-row"
                >
                    <div class="flex items-center gap-2">
                        <i class="fa-solid fa-location-dot text-rose-400"></i>
                        <span
                            >Jl. Aipda KS Tubun No. 2, Cigadung, Kec. Subang,
                            Kabupaten Subang</span
                        >
                    </div>

                    <div
                        class="font-display flex items-center gap-2 font-bold tracking-wider text-emerald-300"
                    >
                        <i class="fa-solid fa-landmark"></i>
                        <span>SUBANG JAWARA JAYA</span>
                    </div>
                </div>
            </div>
        </section>

        <!-- ===================================================================== -->
        <!-- VIEW 1: HALAMAN KEDUA (FORMULIR KUNJUNGAN & PORTAL PETUGAS)           -->
        <!-- ===================================================================== -->
        <section
            v-else-if="currentMode === 'form'"
            class="relative flex min-h-[calc(100vh-65px)] flex-col justify-center overflow-hidden px-4 py-10 sm:px-6 lg:px-8"
        >
            <!-- Background Foto Gedung Perpusda Subang Fullscreen Realistis & Jernih -->
            <div class="pointer-events-none fixed inset-0 z-0">
                <img
                    src="/images/gedung-perpusda.jpg"
                    alt="Gedung Perpustakaan Daerah Kabupaten Subang"
                    class="h-full w-full object-cover object-center transition-all duration-700"
                />
                <!-- Overlay Gradien Lembut (Foto Gedung Tetap Jelas & Kontras Teks Tajam) -->
                <div
                    class="absolute inset-0 bg-gradient-to-b from-slate-950/90 via-slate-950/65 to-slate-950/90"
                ></div>
                <div
                    class="absolute inset-0 bg-gradient-to-r from-slate-950/70 via-transparent to-slate-950/70"
                ></div>
            </div>

            <div
                class="relative z-10 mx-auto w-full max-w-lg transition-all duration-300"
            >
                <!-- Navigasi Atas Form: Tombol Kembali ke Halaman Utama -->
                <div
                    class="mb-6 flex flex-wrap items-center justify-between gap-3"
                >
                    <button
                        type="button"
                        @click="backToPortal"
                        class="inline-flex items-center gap-2 rounded-2xl border border-white/20 bg-slate-900/80 px-4 py-2.5 text-xs font-bold text-slate-200 shadow-lg backdrop-blur-md transition hover:border-white/40 hover:bg-slate-800 hover:text-white active:scale-95"
                    >
                        <i class="fa-solid fa-arrow-left text-emerald-400"></i>
                        <span>Kembali ke Halaman Awal</span>
                    </button>

                    <button
                        type="button"
                        @click="
                            openQrModal(
                                selectedRoomSlug === 'tik'
                                    ? 'tik'
                                    : 'referensi',
                            )
                        "
                        class="inline-flex cursor-pointer items-center gap-2 rounded-2xl border border-emerald-400/40 bg-emerald-500/25 px-3.5 py-2 text-xs font-bold text-emerald-300 shadow-md backdrop-blur-md transition hover:bg-emerald-500/40 hover:text-white active:scale-95"
                        title="Klik untuk melihat dan memindai QR Code Ruangan dengan smartphone"
                    >
                        <i class="fa-solid fa-qrcode text-emerald-400"></i>
                        <span
                            >Scan QR Ruangan ({{
                                selectedRoomSlug === 'referensi'
                                    ? 'REF-01'
                                    : 'TIK-01'
                            }})</span
                        >
                    </button>
                </div>

                <!-- Header Halaman Formulir -->
                <div class="mb-6 space-y-1.5 text-center">
                    <h2
                        class="font-display text-2xl font-extrabold text-white drop-shadow sm:text-3xl"
                    >
                        {{
                            portalTab === 'guest'
                                ? 'Formulir Kunjungan Pemustaka'
                                : 'Portal Login Pustakawan'
                        }}
                    </h2>
                    <p class="text-xs text-slate-300 sm:text-sm">
                        {{
                            portalTab === 'guest'
                                ? 'Silakan isi data kehadiran di bawah ini untuk mengakses Ruangan Perpusda Subang'
                                : 'Masuk untuk mengelola data kunjungan, statistik, dan cetak QR Code'
                        }}
                    </p>
                </div>

                <!-- KARTU FORMULIR BUKU TAMU DIGITAL & LOGIN PETUGAS (CENTERED) -->
                <div
                    id="portal-form-card"
                    class="overflow-hidden rounded-3xl border border-white/20 bg-white/95 p-6 shadow-2xl shadow-slate-950/80 backdrop-blur-xl transition-all duration-300 sm:p-7"
                >
                    <!-- Switcher Tab Buku Tamu vs Login Petugas -->
                    <div
                        class="mb-6 grid grid-cols-2 gap-1.5 rounded-2xl bg-slate-100 p-1.5 shadow-inner"
                    >
                        <button
                            type="button"
                            @click="portalTab = 'guest'"
                            :class="[
                                'flex items-center justify-center gap-2 rounded-xl px-3 py-2.5 text-xs font-bold transition-all sm:text-sm',
                                portalTab === 'guest'
                                    ? 'bg-white text-blue-900 shadow-sm'
                                    : 'text-slate-600 hover:text-slate-900',
                            ]"
                        >
                            <i
                                class="fa-solid fa-clipboard-user text-emerald-600"
                            ></i>
                            <span>Buku Tamu</span>
                        </button>
                        <button
                            type="button"
                            @click="portalTab = 'admin'"
                            :class="[
                                'flex items-center justify-center gap-2 rounded-xl px-3 py-2.5 text-xs font-bold transition-all sm:text-sm',
                                portalTab === 'admin'
                                    ? 'bg-white text-rose-700 shadow-sm'
                                    : 'text-slate-600 hover:text-slate-900',
                            ]"
                        >
                            <i
                                class="fa-solid fa-user-shield text-rose-700"
                            ></i>
                            <span>Login Petugas</span>
                        </button>
                    </div>

                    <!-- TAB 1: FORM BUKU TAMU PENGUNJUNG -->
                    <div v-if="portalTab === 'guest'" class="space-y-4">
                        <div
                            class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-100 pb-3"
                        >
                            <div>
                                <h3
                                    class="font-display text-base font-extrabold text-slate-900"
                                >
                                    Formulir Kunjungan Pemustaka
                                </h3>
                                <p class="text-xs text-slate-500">
                                    Silakan lengkapi data diri Anda untuk
                                    mengakses ruangan
                                </p>
                            </div>
                            <span
                                class="inline-flex items-center gap-1.5 rounded-full border border-emerald-300 bg-emerald-50 px-3 py-1 text-[11px] font-bold text-emerald-800 shadow-2xs"
                            >
                                <i
                                    class="fa-solid fa-qrcode animate-pulse text-emerald-600"
                                ></i>
                                <span
                                    >Scan QR Terdeteksi:
                                    {{
                                        selectedRoomSlug === 'referensi'
                                            ? 'REF-01'
                                            : 'TIK-01'
                                    }}</span
                                >
                            </span>
                        </div>

                        <!-- Banner Alternatif Google Form -->
                        <div
                            class="flex flex-col items-center justify-between gap-3 rounded-2xl border-2 border-emerald-400 bg-gradient-to-r from-emerald-50 via-teal-50 to-emerald-50 p-3.5 text-xs text-emerald-950 shadow-sm sm:flex-row"
                        >
                            <div class="flex items-center gap-2.5">
                                <div
                                    class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-emerald-600 text-white shadow-xs"
                                >
                                    <i
                                        class="fa-brands fa-google text-base text-white"
                                    ></i>
                                </div>
                                <div>
                                    <p class="font-extrabold text-emerald-950">
                                        Google Formulir Pemustaka Resmi
                                        Terintegrasi
                                    </p>
                                    <p class="text-[11px] text-emerald-800">
                                        Scan QR langsung mengarahkan ke Google
                                        Form
                                        {{
                                            selectedRoomSlug === 'referensi'
                                                ? 'Ruang Referensi'
                                                : 'Ruangan TIK'
                                        }}
                                    </p>
                                </div>
                            </div>
                            <a
                                :href="getRoomQrUrl(selectedRoomSlug)"
                                target="_blank"
                                class="flex w-full shrink-0 items-center justify-center gap-2 rounded-xl bg-gradient-to-r from-emerald-600 to-teal-700 px-4 py-2 text-xs font-bold text-white shadow-sm transition hover:from-emerald-700 hover:to-teal-800 active:scale-95 sm:w-auto"
                            >
                                <i
                                    class="fa-brands fa-google text-xs text-emerald-100"
                                ></i>
                                <span
                                    >Buka Google Form ({{
                                        selectedRoomSlug === 'referensi'
                                            ? 'Ruang Referensi'
                                            : 'Ruangan TIK'
                                    }})</span
                                >
                                <i
                                    class="fa-solid fa-arrow-up-right-from-square text-[10px]"
                                ></i>
                            </a>
                        </div>

                        <!-- Banner Status Ruangan Terpilih (Hasil Scan QR / Pilihan Pengunjung) -->
                        <div
                            :class="[
                                'flex flex-col justify-between gap-3 rounded-2xl border p-4 shadow-sm transition-all sm:flex-row sm:items-center',
                                selectedRoomSlug === 'referensi'
                                    ? 'border-blue-300 bg-gradient-to-r from-blue-50/90 to-indigo-50/80 text-blue-900'
                                    : 'border-emerald-300 bg-gradient-to-r from-emerald-50/90 to-teal-50/80 text-emerald-900',
                            ]"
                        >
                            <div class="flex items-center gap-3.5">
                                <div
                                    :class="[
                                        'flex h-12 w-12 shrink-0 items-center justify-center rounded-2xl text-white shadow-md',
                                        selectedRoomSlug === 'referensi'
                                            ? 'bg-gradient-to-br from-blue-600 to-indigo-700'
                                            : 'bg-gradient-to-br from-emerald-600 to-teal-700',
                                    ]"
                                >
                                    <i
                                        :class="[
                                            'fa-solid text-xl',
                                            selectedRoomSlug === 'referensi'
                                                ? 'fa-book-open-reader'
                                                : 'fa-computer',
                                        ]"
                                    ></i>
                                </div>
                                <div>
                                    <div class="flex items-center gap-2">
                                        <span
                                            class="text-[10px] font-bold tracking-wider text-slate-500 uppercase"
                                            >Lokasi Masuk:</span
                                        >
                                        <span
                                            :class="[
                                                'rounded-full px-2.5 py-0.5 text-[10px] font-extrabold tracking-wide uppercase shadow-2xs',
                                                selectedRoomSlug === 'referensi'
                                                    ? 'bg-blue-600 text-white'
                                                    : 'bg-emerald-600 text-white',
                                            ]"
                                        >
                                            {{
                                                selectedRoomSlug === 'referensi'
                                                    ? 'KODE: REF-01'
                                                    : 'KODE: TIK-01'
                                            }}
                                        </span>
                                    </div>
                                    <h4
                                        class="font-display text-base font-extrabold text-slate-900"
                                    >
                                        {{
                                            selectedRoomSlug === 'referensi'
                                                ? 'Ruangan Referensi'
                                                : 'Ruangan TIK'
                                        }}
                                    </h4>
                                    <p class="text-[11px] text-slate-600">
                                        {{
                                            selectedRoomSlug === 'referensi'
                                                ? 'Koleksi khusus, naskah kuno, riset skripsi & deposit daerah'
                                                : 'Komputer penelusuran, internet cepat gratis & e-book iSubang'
                                        }}
                                    </p>
                                </div>
                            </div>

                            <span
                                class="inline-flex items-center gap-1.5 self-start rounded-xl border border-emerald-400 bg-white px-3 py-1.5 text-[11px] font-bold text-emerald-700 shadow-2xs sm:self-center"
                            >
                                <i
                                    class="fa-solid fa-circle-check text-emerald-500"
                                ></i>
                                <span>Terhubung Database</span>
                            </span>
                        </div>

                        <!-- Pilihan Beralih Ruangan Tujuan -->
                        <div>
                            <div
                                class="mb-1.5 flex items-center justify-between"
                            >
                                <label class="text-xs font-bold text-slate-700">
                                    Pilih / Ganti Ruangan Tujuan:
                                    <span class="text-rose-600">*</span>
                                </label>
                                <span class="text-[11px] text-slate-500"
                                    >Klik kartu untuk beralih</span
                                >
                            </div>
                            <div class="grid grid-cols-2 gap-2.5">
                                <button
                                    type="button"
                                    @click="selectRoom('referensi')"
                                    :class="[
                                        'flex items-center gap-3 rounded-2xl border-2 p-3 text-left transition-all',
                                        selectedRoomSlug === 'referensi'
                                            ? 'border-blue-600 bg-blue-50/70 shadow-sm'
                                            : 'border-slate-200 bg-white hover:border-blue-300',
                                    ]"
                                >
                                    <div
                                        class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-blue-600 text-white shadow"
                                    >
                                        <i
                                            class="fa-solid fa-book-open-reader text-base"
                                        ></i>
                                    </div>
                                    <div class="min-w-0">
                                        <p
                                            class="truncate text-xs font-extrabold text-slate-900"
                                        >
                                            Ruangan Referensi
                                        </p>
                                        <p
                                            class="text-[10px] font-semibold text-blue-700"
                                        >
                                            Kode: REF-01
                                        </p>
                                    </div>
                                </button>

                                <button
                                    type="button"
                                    @click="selectRoom('tik')"
                                    :class="[
                                        'flex items-center gap-3 rounded-2xl border-2 p-3 text-left transition-all',
                                        selectedRoomSlug === 'tik'
                                            ? 'border-emerald-600 bg-emerald-50/70 shadow-sm'
                                            : 'border-slate-200 bg-white hover:border-emerald-300',
                                    ]"
                                >
                                    <div
                                        class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-emerald-600 text-white shadow"
                                    >
                                        <i
                                            class="fa-solid fa-computer text-base"
                                        ></i>
                                    </div>
                                    <div class="min-w-0">
                                        <p
                                            class="truncate text-xs font-extrabold text-slate-900"
                                        >
                                            Ruangan TIK
                                        </p>
                                        <p
                                            class="text-[10px] font-semibold text-emerald-700"
                                        >
                                            Kode: TIK-01
                                        </p>
                                    </div>
                                </button>
                            </div>
                        </div>

                        <!-- Form Check-In -->
                        <form
                            @submit.prevent="submitPortalCheckin"
                            class="space-y-3.5 pt-1"
                        >
                            <div>
                                <label
                                    class="mb-1 block text-xs font-bold text-slate-700"
                                >
                                    Nama Lengkap Pengunjung
                                    <span class="text-rose-600">*</span>
                                </label>
                                <div class="relative">
                                    <i
                                        class="fa-solid fa-user absolute top-1/2 left-3.5 -translate-y-1/2 text-xs text-slate-400"
                                    ></i>
                                    <input
                                        type="text"
                                        id="portal-visitor-name"
                                        v-model="portalForm.visitor_name"
                                        required
                                        placeholder="Ketik nama lengkap Anda..."
                                        class="w-full rounded-xl border border-slate-300 bg-slate-50 py-2.5 pr-3.5 pl-9 text-sm shadow-2xs transition outline-none focus:border-blue-500 focus:bg-white focus:ring-2 focus:ring-blue-500"
                                    />
                                </div>
                            </div>

                            <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                                <div>
                                    <label
                                        class="mb-1 block text-xs font-bold text-slate-700"
                                    >
                                        Anggota / Non-Anggota
                                        <span
                                            class="text-[10px] font-normal text-slate-400"
                                            >(Isi apabila anggota)</span
                                        >
                                    </label>
                                    <div class="relative">
                                        <i
                                            class="fa-solid fa-id-card absolute top-1/2 left-3.5 -translate-y-1/2 text-xs text-slate-400"
                                        ></i>
                                        <input
                                            type="text"
                                            v-model="portalForm.member_number"
                                            placeholder="Isi No. Anggota jika anggota (kosongkan jika Non-Anggota)"
                                            class="w-full rounded-xl border border-slate-300 bg-slate-50 py-2 pr-3 pl-9 text-xs shadow-2xs transition outline-none focus:bg-white focus:ring-2 focus:ring-blue-500"
                                        />
                                    </div>
                                </div>
                                <div>
                                    <label
                                        class="mb-1 block text-xs font-bold text-slate-700"
                                    >
                                        No. WhatsApp / HP
                                        <span
                                            class="text-[10px] font-normal text-slate-400"
                                            >(Opsional)</span
                                        >
                                    </label>
                                    <div class="relative">
                                        <i
                                            class="fa-solid fa-phone absolute top-1/2 left-3.5 -translate-y-1/2 text-xs text-slate-400"
                                        ></i>
                                        <input
                                            type="tel"
                                            v-model="portalForm.phone_number"
                                            placeholder="08xxxxxxxxxx"
                                            class="w-full rounded-xl border border-slate-300 bg-slate-50 py-2 pr-3 pl-9 text-xs shadow-2xs transition outline-none focus:bg-white focus:ring-2 focus:ring-blue-500"
                                        />
                                    </div>
                                </div>
                            </div>

                            <!-- Kategori Pengunjung -->
                            <div>
                                <label
                                    class="mb-1.5 block text-xs font-bold text-slate-700"
                                >
                                    Kategori Pengunjung
                                    <span class="text-rose-600">*</span>
                                </label>
                                <div
                                    class="grid grid-cols-2 gap-2 sm:grid-cols-4"
                                >
                                    <label
                                        v-for="cat in [
                                            'Pelajar',
                                            'Mahasiswa',
                                            'ASN/Pegawai',
                                            'Umum',
                                        ]"
                                        :key="cat"
                                        class="cursor-pointer"
                                    >
                                        <input
                                            type="radio"
                                            v-model="portalForm.category"
                                            :value="cat"
                                            class="peer sr-only"
                                        />
                                        <div
                                            class="rounded-xl border border-slate-300 bg-slate-50 px-2.5 py-2.5 text-center text-xs font-bold text-slate-600 shadow-2xs transition peer-checked:border-blue-600 peer-checked:bg-blue-600 peer-checked:text-white"
                                        >
                                            {{ cat }}
                                        </div>
                                    </label>
                                </div>
                            </div>

                            <!-- Asal Sekolah / Kampus / Kecamatan -->
                            <div>
                                <label
                                    class="mb-1 block text-xs font-bold text-slate-700"
                                >
                                    Asal Sekolah / Kampus / Instansi / Kecamatan
                                    <span class="text-rose-600">*</span>
                                </label>
                                <div class="relative">
                                    <i
                                        class="fa-solid fa-building-columns absolute top-1/2 left-3.5 -translate-y-1/2 text-xs text-slate-400"
                                    ></i>
                                    <input
                                        type="text"
                                        v-model="
                                            portalForm.institution_or_district
                                        "
                                        required
                                        placeholder="Contoh: SMAN 1 Subang / UNSUB / Kec. Pagaden"
                                        class="w-full rounded-xl border border-slate-300 bg-slate-50 py-2.5 pr-3.5 pl-9 text-sm shadow-2xs transition outline-none focus:bg-white focus:ring-2 focus:ring-blue-500"
                                    />
                                </div>
                            </div>

                            <!-- Keperluan Kunjungan (Dinamis Sesuai Ruangan) -->
                            <div>
                                <label
                                    class="mb-1 block text-xs font-bold text-slate-700"
                                >
                                    Keperluan Kunjungan
                                    <span class="text-rose-600">*</span>
                                </label>
                                <div class="relative">
                                    <select
                                        v-model="portalForm.purpose"
                                        required
                                        class="w-full appearance-none rounded-xl border border-slate-300 bg-slate-50 py-2.5 pr-9 pl-3.5 text-xs font-semibold text-slate-800 shadow-2xs transition outline-none focus:bg-white focus:ring-2 focus:ring-blue-500 sm:text-sm"
                                    >
                                        <option
                                            v-for="p in currentRoomPurposes"
                                            :key="p"
                                            :value="p"
                                        >
                                            {{ p }}
                                        </option>
                                    </select>
                                    <i
                                        class="fa-solid fa-chevron-down pointer-events-none absolute top-1/2 right-3.5 -translate-y-1/2 text-xs text-slate-400"
                                    ></i>
                                </div>
                            </div>

                            <button
                                type="submit"
                                :disabled="portalForm.processing"
                                class="font-display mt-3 flex w-full transform items-center justify-center gap-2 rounded-2xl bg-gradient-to-r from-emerald-600 via-teal-600 to-emerald-700 px-5 py-3.5 text-sm font-extrabold text-white shadow-lg shadow-emerald-700/30 transition hover:from-emerald-700 hover:to-teal-800 active:scale-[0.99] disabled:opacity-50"
                            >
                                <i
                                    :class="[
                                        'fa-solid text-base',
                                        portalForm.processing
                                            ? 'fa-spinner fa-spin'
                                            : 'fa-circle-check',
                                    ]"
                                ></i>
                                <span>{{
                                    portalForm.processing
                                        ? 'Menyimpan & Mendaftarkan...'
                                        : 'SIMPAN & CHECK-IN KUNJUNGAN'
                                }}</span>
                            </button>
                        </form>
                    </div>

                    <!-- TAB 2: FORM LOGIN PETUGAS / ADMIN -->
                    <div v-else class="space-y-4">
                        <div class="text-center">
                            <div
                                class="mx-auto mb-2.5 flex h-14 w-14 items-center justify-center rounded-2xl border border-rose-200 bg-rose-50 text-rose-700 shadow-sm"
                            >
                                <i class="fa-solid fa-user-shield text-2xl"></i>
                            </div>
                            <h3
                                class="font-display text-lg font-extrabold text-slate-900"
                            >
                                Portal Login Pustakawan
                            </h3>
                            <p class="text-xs text-slate-500">
                                Kelola buku tamu, rekap statistik & cetak QR
                                Code
                            </p>
                        </div>

                        <!-- Info Akses Default -->
                        <div
                            class="rounded-xl border border-blue-200 bg-blue-50/70 p-3 text-left text-[11px] text-blue-900"
                        >
                            <p class="flex items-center gap-1.5 font-bold">
                                <i
                                    class="fa-solid fa-circle-info text-blue-600"
                                ></i>
                                <span>Kredensial Petugas Default:</span>
                            </p>
                            <p class="mt-0.5 text-blue-800">
                                Email:
                                <strong class="font-mono"
                                    >pustakawan@perpusda.subang.go.id</strong
                                >
                                • Sandi:
                                <strong class="font-mono">subangjawara</strong>
                            </p>
                        </div>

                        <form
                            @submit.prevent="handleAdminLogin"
                            class="space-y-3.5"
                        >
                            <div>
                                <label
                                    class="mb-1 block text-xs font-bold text-slate-700"
                                    >Email / NIP Petugas *</label
                                >
                                <div class="relative">
                                    <i
                                        class="fa-solid fa-envelope absolute top-1/2 left-3.5 -translate-y-1/2 text-xs text-slate-400"
                                    ></i>
                                    <input
                                        type="text"
                                        v-model="adminLoginData.email"
                                        required
                                        class="w-full rounded-xl border border-slate-300 bg-slate-50 py-2.5 pr-3.5 pl-9 text-sm shadow-2xs outline-none focus:bg-white focus:ring-2 focus:ring-rose-600"
                                    />
                                </div>
                            </div>

                            <div>
                                <label
                                    class="mb-1 block text-xs font-bold text-slate-700"
                                    >Kata Sandi *</label
                                >
                                <div class="relative">
                                    <i
                                        class="fa-solid fa-lock absolute top-1/2 left-3.5 -translate-y-1/2 text-xs text-slate-400"
                                    ></i>
                                    <input
                                        type="password"
                                        v-model="adminLoginData.password"
                                        required
                                        class="w-full rounded-xl border border-slate-300 bg-slate-50 py-2.5 pr-3.5 pl-9 text-sm shadow-2xs outline-none focus:bg-white focus:ring-2 focus:ring-rose-600"
                                    />
                                </div>
                            </div>

                            <div>
                                <label
                                    class="mb-1 block text-xs font-bold text-slate-700"
                                    >Unit Ruangan Tugas</label
                                >
                                <select
                                    v-model="adminLoginData.unit"
                                    class="w-full rounded-xl border border-slate-300 bg-slate-50 px-3.5 py-2.5 text-sm font-semibold text-slate-800 shadow-2xs outline-none focus:ring-2 focus:ring-rose-600"
                                >
                                    <option value="all">
                                        Super Admin (Semua Ruangan)
                                    </option>
                                    <option value="referensi">
                                        Petugas Ruangan Referensi
                                    </option>
                                    <option value="tik">
                                        Petugas Ruangan TIK
                                    </option>
                                </select>
                            </div>

                            <button
                                type="submit"
                                class="font-display flex w-full items-center justify-center gap-2 rounded-2xl bg-gradient-to-r from-slate-900 to-rose-900 px-5 py-3.5 text-sm font-bold text-white shadow-lg transition hover:from-slate-800 hover:to-rose-800"
                            >
                                <i class="fa-solid fa-right-to-bracket"></i>
                                <span>MASUK KE DASHBOARD ADMIN</span>
                            </button>
                        </form>
                    </div>

                    <!-- Tombol Kembali Ke Halaman Awal -->
                    <div
                        class="mt-6 border-t border-slate-100 pt-3 text-center"
                    >
                        <button
                            type="button"
                            @click="backToPortal"
                            class="inline-flex items-center gap-1.5 text-xs font-semibold text-slate-500 transition hover:text-slate-800"
                        >
                            <i class="fa-solid fa-arrow-left text-[10px]"></i>
                            <span>Kembali ke Halaman Awal Masuk Web</span>
                        </button>
                    </div>
                </div>
            </div>
        </section>

        <!-- MODAL BUKTI CHECK-IN BERHASIL -->
        <div
            v-if="showPortalReceipt && latestReceipt"
            class="fixed inset-0 z-50 flex items-center justify-center bg-slate-950/75 p-4 backdrop-blur-md"
        >
            <div
                class="w-full max-w-sm overflow-hidden rounded-3xl border border-slate-200 bg-white shadow-2xl"
            >
                <div
                    class="bg-gradient-to-r from-emerald-600 to-teal-600 p-6 text-center text-white"
                >
                    <div
                        class="mx-auto mb-3 flex h-16 w-16 animate-pulse items-center justify-center rounded-full bg-white/20"
                    >
                        <i
                            class="fa-solid fa-circle-check text-3xl text-white"
                        ></i>
                    </div>
                    <h3 class="font-display text-xl font-extrabold">
                        Check-In Berhasil!
                    </h3>
                    <p class="mt-1 text-xs text-emerald-100">
                        Dinas Perpustakaan Daerah Kab. Subang
                    </p>
                </div>
                <div class="space-y-3 p-6 text-xs">
                    <div
                        class="flex justify-between border-b border-slate-100 py-1.5"
                    >
                        <span class="text-slate-500">ID Kunjungan</span>
                        <span class="font-mono font-bold text-slate-900">{{
                            latestReceipt.log_code
                        }}</span>
                    </div>
                    <div
                        class="flex justify-between border-b border-slate-100 py-1.5"
                    >
                        <span class="text-slate-500">Nama Pengunjung</span>
                        <span class="font-bold text-slate-900">{{
                            latestReceipt.name
                        }}</span>
                    </div>
                    <div
                        class="flex justify-between border-b border-slate-100 py-1.5"
                    >
                        <span class="text-slate-500">Ruangan Tujuan</span>
                        <span class="font-bold text-blue-700">{{
                            latestReceipt.room_name
                        }}</span>
                    </div>
                    <div
                        class="flex justify-between border-b border-slate-100 py-1.5"
                    >
                        <span class="text-slate-500">Keperluan</span>
                        <span
                            class="max-w-[180px] text-right font-semibold text-slate-800"
                            >{{ latestReceipt.purpose }}</span
                        >
                    </div>
                    <div
                        class="flex justify-between border-b border-slate-100 py-1.5"
                    >
                        <span class="text-slate-500">Waktu Masuk</span>
                        <span class="font-bold text-emerald-600">{{
                            latestReceipt.check_in_time
                        }}</span>
                    </div>
                    <div class="flex justify-between py-1.5">
                        <span class="text-slate-500">Metode</span>
                        <span class="font-bold text-blue-600"
                            ><i class="fa-solid fa-qrcode mr-1"></i>Scan QR
                            Code</span
                        >
                    </div>

                    <div class="space-y-2 pt-3">
                        <button
                            type="button"
                            @click="
                                showPortalReceipt = false;
                                currentMode = 'admin';
                                adminTab = 'logs';
                            "
                            class="flex w-full items-center justify-center gap-2 rounded-xl bg-slate-900 px-4 py-3 font-bold text-white transition hover:bg-slate-800"
                        >
                            <i
                                class="fa-solid fa-table-list text-emerald-400"
                            ></i>
                            <span>Buka di Data Log Buku Tamu</span>
                        </button>
                        <button
                            type="button"
                            @click="
                                showPortalReceipt = false;
                                currentMode = 'portal';
                            "
                            class="w-full rounded-xl bg-slate-100 px-4 py-2.5 font-bold text-slate-700 transition hover:bg-slate-200"
                        >
                            Selesai & Kembali ke Halaman Utama
                        </button>
                    </div>
                </div>
            </div>
        </div>

        <!-- ===================================================================== -->
        <!-- VIEW 1: DASHBOARD ADMIN / PUSTAKAWAN (DESKTOP VIEW)                   -->
        <!-- ===================================================================== -->
        <div
            v-if="currentMode === 'admin'"
            class="flex min-h-[calc(100vh-65px)] flex-col bg-slate-100 lg:flex-row"
        >
            <!-- Sidebar Navigasi Admin -->
            <aside
                class="flex w-full shrink-0 flex-col justify-between border-b border-slate-200 bg-white shadow-2xs lg:sticky lg:top-[65px] lg:h-[calc(100vh-65px)] lg:w-72 lg:border-r lg:border-b-0"
            >
                <!-- Bagian Atas: Brand & Menu -->
                <div class="flex-1 overflow-y-auto">
                    <!-- Brand Header -->
                    <div
                        class="border-b border-slate-100 bg-gradient-to-b from-slate-50/80 to-white p-5"
                    >
                        <div class="flex items-center gap-3">
                            <div
                                class="flex h-11 w-11 shrink-0 items-center justify-center rounded-2xl bg-white p-1.5 shadow-sm ring-1 ring-slate-200"
                            >
                                <img
                                    src="/images/logo-perpusda.png"
                                    alt="Logo Perpusda Subang"
                                    class="h-full w-full object-contain"
                                />
                            </div>
                            <div class="min-w-0 flex-1">
                                <h2
                                    class="truncate text-sm font-extrabold tracking-tight text-slate-900"
                                >
                                    PERPUSDA SUBANG
                                </h2>
                                <p
                                    class="flex items-center gap-1.5 text-[11px] font-bold text-blue-700"
                                >
                                    <span
                                        class="inline-block h-2 w-2 rounded-full bg-emerald-500 shadow-xs shadow-emerald-500/50"
                                    ></span>
                                    <span>SIM-TAMU Digital</span>
                                </p>
                            </div>
                        </div>
                    </div>

                    <!-- Navigation Items -->
                    <div class="space-y-6 p-4">
                        <!-- Grup 1: Menu Utama -->
                        <div class="space-y-1">
                            <p
                                class="px-3 text-[10px] font-extrabold tracking-wider text-slate-400 uppercase"
                            >
                                Menu Utama
                            </p>
                            <nav
                                class="flex gap-1.5 overflow-x-auto pb-1 lg:flex-col lg:pb-0"
                            >
                                <button
                                    type="button"
                                    @click="adminTab = 'dashboard'"
                                    :class="[
                                        'flex w-full items-center justify-between rounded-xl px-3.5 py-2.5 text-xs font-bold whitespace-nowrap transition-all duration-200 sm:text-sm',
                                        adminTab === 'dashboard'
                                            ? 'bg-blue-600 text-white shadow-sm ring-1 shadow-blue-600/30 ring-blue-500'
                                            : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900',
                                    ]"
                                >
                                    <div class="flex items-center gap-3">
                                        <i
                                            class="fa-solid fa-chart-pie w-4 text-center text-sm"
                                            :class="
                                                adminTab === 'dashboard'
                                                    ? 'text-white'
                                                    : 'text-blue-600'
                                            "
                                        ></i>
                                        <span>Dashboard Utama</span>
                                    </div>
                                    <i
                                        v-if="adminTab === 'dashboard'"
                                        class="fa-solid fa-chevron-right text-[10px] text-blue-200"
                                    ></i>
                                </button>

                                <button
                                    type="button"
                                    @click="adminTab = 'logs'"
                                    :class="[
                                        'flex w-full items-center justify-between rounded-xl px-3.5 py-2.5 text-xs font-bold whitespace-nowrap transition-all duration-200 sm:text-sm',
                                        adminTab === 'logs'
                                            ? 'bg-blue-600 text-white shadow-sm ring-1 shadow-blue-600/30 ring-blue-500'
                                            : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900',
                                    ]"
                                >
                                    <div class="flex items-center gap-3">
                                        <i
                                            class="fa-solid fa-table-list w-4 text-center text-sm"
                                            :class="
                                                adminTab === 'logs'
                                                    ? 'text-white'
                                                    : 'text-blue-600'
                                            "
                                        ></i>
                                        <span>Log Buku Tamu</span>
                                    </div>
                                    <span
                                        :class="[
                                            'rounded-full px-2 py-0.5 text-[10px] font-extrabold',
                                            adminTab === 'logs'
                                                ? 'bg-white/20 text-white'
                                                : 'bg-slate-100 text-slate-700',
                                        ]"
                                    >
                                        {{ props.kpi?.total ?? 0 }}
                                    </span>
                                </button>
                            </nav>
                        </div>

                        <!-- Grup 2: Layanan & Integrasi -->
                        <div class="space-y-1">
                            <p
                                class="px-3 text-[10px] font-extrabold tracking-wider text-slate-400 uppercase"
                            >
                                Layanan & Integrasi
                            </p>
                            <nav
                                class="flex gap-1.5 overflow-x-auto pb-1 lg:flex-col lg:pb-0"
                            >
                                <button
                                    type="button"
                                    @click="adminTab = 'qrcodes'"
                                    :class="[
                                        'flex w-full items-center justify-between rounded-xl px-3.5 py-2.5 text-xs font-bold whitespace-nowrap transition-all duration-200 sm:text-sm',
                                        adminTab === 'qrcodes'
                                            ? 'bg-blue-600 text-white shadow-sm ring-1 shadow-blue-600/30 ring-blue-500'
                                            : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900',
                                    ]"
                                >
                                    <div class="flex items-center gap-3">
                                        <i
                                            class="fa-solid fa-qrcode w-4 text-center text-sm"
                                            :class="
                                                adminTab === 'qrcodes'
                                                    ? 'text-white'
                                                    : 'text-blue-600'
                                            "
                                        ></i>
                                        <span>Kelola QR Ruangan</span>
                                    </div>
                                    <span
                                        :class="[
                                            'rounded-full px-2 py-0.5 text-[10px] font-extrabold',
                                            adminTab === 'qrcodes'
                                                ? 'bg-white/20 text-white'
                                                : 'bg-blue-100 text-blue-700',
                                        ]"
                                    >
                                        2 Ruang
                                    </span>
                                </button>

                                <button
                                    type="button"
                                    @click="adminTab = 'gform'"
                                    :class="[
                                        'flex w-full items-center justify-between rounded-xl px-3.5 py-2.5 text-xs font-bold whitespace-nowrap transition-all duration-200 sm:text-sm',
                                        adminTab === 'gform'
                                            ? 'bg-emerald-600 text-white shadow-sm ring-1 shadow-emerald-600/30 ring-emerald-500'
                                            : 'text-slate-600 hover:bg-emerald-50/70 hover:text-emerald-900',
                                    ]"
                                >
                                    <div class="flex items-center gap-3">
                                        <i
                                            class="fa-brands fa-google w-4 text-center text-sm"
                                            :class="
                                                adminTab === 'gform'
                                                    ? 'text-white'
                                                    : 'text-emerald-600'
                                            "
                                        ></i>
                                        <span>Integrasi Google Form</span>
                                    </div>
                                    <span
                                        v-if="props.kpi?.gform_count"
                                        :class="[
                                            'rounded-full px-2 py-0.5 text-[10px] font-extrabold',
                                            adminTab === 'gform'
                                                ? 'bg-white/20 text-white'
                                                : 'bg-emerald-100 text-emerald-800',
                                        ]"
                                    >
                                        {{ props.kpi.gform_count }}
                                    </span>
                                </button>
                            </nav>
                        </div>

                        <!-- Grup 3: Aksi Cepat -->
                        <div class="space-y-1">
                            <p
                                class="px-3 text-[10px] font-extrabold tracking-wider text-slate-400 uppercase"
                            >
                                Aksi Cepat
                            </p>
                            <div class="space-y-1.5 pt-0.5">
                                <button
                                    type="button"
                                    @click="showManualModal = true"
                                    class="flex w-full items-center gap-2.5 rounded-xl border border-blue-200 bg-blue-50/70 px-3.5 py-2 text-xs font-bold text-blue-800 shadow-2xs transition hover:bg-blue-100 active:scale-98"
                                >
                                    <i
                                        class="fa-solid fa-user-plus text-blue-600"
                                    ></i>
                                    <span>Input Manual Walk-In</span>
                                </button>

                                <button
                                    type="button"
                                    @click="backToPortal"
                                    class="flex w-full items-center gap-2.5 rounded-xl border border-slate-200 bg-white px-3.5 py-2 text-xs font-bold text-slate-700 shadow-2xs transition hover:bg-slate-50 active:scale-98"
                                >
                                    <i
                                        class="fa-solid fa-arrow-left text-slate-500"
                                    ></i>
                                    <span>Lihat Halaman Awal</span>
                                </button>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Bagian Bawah / Profil Pustakawan -->
                <div class="border-t border-slate-100 bg-slate-50/80 p-4">
                    <div class="flex items-center gap-3">
                        <div
                            class="relative flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-gradient-to-tr from-emerald-600 to-teal-700 text-xs font-black text-white shadow-xs"
                        >
                            PS
                            <span
                                class="absolute -top-0.5 -right-0.5 h-2.5 w-2.5 rounded-full border-2 border-white bg-emerald-400 shadow-2xs"
                            ></span>
                        </div>
                        <div class="min-w-0 flex-1">
                            <p
                                class="truncate text-xs leading-tight font-extrabold text-slate-900"
                            >
                                Pustakawan Layanan
                            </p>
                            <p
                                class="flex items-center gap-1 text-[10px] font-semibold text-emerald-700"
                            >
                                <span>Dispusipda Subang</span>
                                <span>•</span>
                                <span class="text-slate-500">Aktif</span>
                            </p>
                        </div>
                    </div>
                </div>
            </aside>

            <!-- Konten Utama Admin -->
            <section
                class="w-full max-w-none min-w-0 flex-1 space-y-6 p-4 sm:p-6 lg:p-8 2xl:px-10"
            >
                <!-- Header Bar Admin -->
                <div
                    class="flex flex-col justify-between gap-4 rounded-2xl border border-slate-200 bg-white p-5 shadow-2xs sm:flex-row sm:items-center"
                >
                    <div>
                        <h1 class="text-xl font-extrabold text-slate-900">
                            {{
                                adminTab === 'dashboard'
                                    ? 'Dashboard Analitik Kunjungan'
                                    : adminTab === 'logs'
                                      ? 'Data Log Buku Tamu Lengkap'
                                      : 'Kelola & Cetak QR Code Ruangan'
                            }}
                        </h1>
                        <p class="mt-0.5 text-xs text-slate-500 sm:text-sm">
                            <i
                                class="fa-regular fa-calendar mr-1.5 text-blue-600"
                            ></i>
                            <span>{{ liveDate || 'Hari ini' }}</span> •
                            Pemantauan Real-Time
                        </p>
                    </div>
                    <div class="flex flex-wrap items-center gap-2.5">
                        <button
                            type="button"
                            @click="showManualModal = true"
                            class="flex items-center gap-2 rounded-xl bg-blue-600 px-4 py-2.5 text-xs font-bold text-white shadow-sm transition hover:bg-blue-700"
                        >
                            <i class="fa-solid fa-plus"></i>
                            <span>Input Manual (Walk-in)</span>
                        </button>
                        <a
                            href="/admin/guest-logs/export?format=excel"
                            class="flex items-center gap-2 rounded-xl bg-emerald-600 px-4 py-2.5 text-xs font-bold text-white shadow-sm transition hover:bg-emerald-700"
                            title="Unduh laporan berformat Excel resmi siap cetak lengkap dengan Kop Surat & Border"
                        >
                            <i class="fa-solid fa-file-excel"></i>
                            <span>Export Rekap Excel (.XLS)</span>
                        </a>
                        <a
                            href="/admin/guest-logs/export?format=csv"
                            class="flex items-center gap-2 rounded-xl bg-slate-800 px-3.5 py-2.5 text-xs font-bold text-white shadow-sm transition hover:bg-slate-700"
                            title="Unduh data tabel dalam format CSV"
                        >
                            <i
                                class="fa-solid fa-file-csv text-emerald-400"
                            ></i>
                            <span>CSV</span>
                        </a>
                    </div>
                </div>

                <!-- SUB-VIEW A: DASHBOARD UTAMA (KPI + CHARTS + DEEP INSIGHTS) -->
                <div v-show="adminTab === 'dashboard'" class="space-y-6">
                    <!-- 4 KPI Cards Ringkasan Kunjungan -->
                    <div
                        class="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4"
                    >
                        <!-- Total Pengunjung Hari Ini & Kumulatif -->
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
                                    <h3
                                        class="text-3xl font-extrabold text-slate-900"
                                    >
                                        {{
                                            props.kpi?.total ??
                                            props.guestLogs?.length ??
                                            0
                                        }}
                                    </h3>
                                    <span
                                        class="text-xs font-semibold text-slate-500"
                                        >Hari ini</span
                                    >
                                </div>
                                <p
                                    class="mt-1.5 text-[11px] font-medium text-emerald-600"
                                >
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
                                    <h3
                                        class="text-3xl font-extrabold text-blue-900"
                                    >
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
                                    <h3
                                        class="text-3xl font-extrabold text-emerald-900"
                                    >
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
                                        props.kpi?.tik_all ??
                                        props.kpi?.tik ??
                                        0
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
                                    class="text-[11px] font-bold tracking-wider text-amber-700 uppercase"
                                >
                                    Sedang Di Ruangan
                                </p>
                                <div class="mt-1 flex items-baseline gap-2">
                                    <h3
                                        class="text-3xl font-extrabold text-amber-950"
                                    >
                                        {{ props.kpi?.active ?? 0 }}
                                    </h3>
                                    <span
                                        class="inline-flex items-center gap-1 text-[10px] font-bold text-amber-700"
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
                                class="flex h-12 w-12 items-center justify-center rounded-2xl bg-amber-50 text-xl text-amber-700 shadow-inner"
                            >
                                <i class="fa-solid fa-user-clock"></i>
                            </div>
                        </div>
                    </div>

                    <!-- 4 Mini Insight Bar (Statistik Operasional & Efektivitas QR) -->
                    <div
                        class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-4"
                    >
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
                                <p
                                    class="text-sm font-extrabold text-slate-900"
                                >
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
                                <p
                                    class="text-sm font-extrabold text-slate-900"
                                >
                                    {{
                                        props.kpi?.peak_hour ?? '10:00 - 11:00'
                                    }}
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
                                <p
                                    class="text-sm font-extrabold text-slate-900"
                                >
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
                                class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-emerald-100 text-emerald-700"
                            >
                                <i class="fa-solid fa-door-open text-base"></i>
                            </div>
                            <div class="min-w-0">
                                <p
                                    class="text-[10px] font-bold tracking-wider text-slate-400 uppercase"
                                >
                                    Status Layanan
                                </p>
                                <p
                                    class="text-sm font-extrabold text-emerald-600"
                                >
                                    Buka (08.00 - 16.00)
                                </p>
                                <p class="text-[10px] text-slate-500">
                                    Senin s/d Sabtu
                                </p>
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
                                    <h3
                                        class="text-base font-bold text-slate-900"
                                    >
                                        Tren Kunjungan per Jam (WIB)
                                    </h3>
                                    <p class="text-xs text-slate-500">
                                        Perbandingan kepadatan Ruangan Referensi
                                        vs Ruangan TIK
                                    </p>
                                </div>
                                <span
                                    class="rounded-lg bg-slate-100 px-2.5 py-1 text-xs font-semibold text-slate-600"
                                    >Live Chart</span
                                >
                            </div>
                            <div class="h-72 w-full">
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
                                    Proporsi berdasarkan status
                                    pendidikan/pekerjaan
                                </p>
                            </div>
                            <div
                                class="flex h-56 w-full items-center justify-center"
                            >
                                <canvas ref="categoryChartCanvas"></canvas>
                            </div>
                            <div
                                class="mt-3 border-t border-slate-100 pt-3 text-center text-xs text-slate-500"
                            >
                                Terhubung langsung dengan database buku tamu
                            </div>
                        </div>
                    </div>

                    <!-- Analisis Mendalam: Top Keperluan & Top Asal Instansi -->
                    <div class="grid grid-cols-1 gap-6 md:grid-cols-2">
                        <!-- Top 5 Keperluan Kunjungan -->
                        <div
                            class="rounded-2xl border border-slate-200 bg-white p-5 shadow-2xs"
                        >
                            <div class="mb-4 flex items-center justify-between">
                                <div>
                                    <h4
                                        class="text-sm font-bold text-slate-900"
                                    >
                                        5 Keperluan Terbanyak
                                    </h4>
                                    <p class="text-xs text-slate-500">
                                        Aktivitas utama pemustaka di
                                        perpustakaan
                                    </p>
                                </div>
                                <span
                                    class="rounded-full bg-blue-50 px-2.5 py-1 text-[10px] font-bold text-blue-700"
                                    >Top Kegiatan</span
                                >
                            </div>

                            <div
                                v-if="
                                    props.topPurposes &&
                                    props.topPurposes.length > 0
                                "
                                class="space-y-3.5"
                            >
                                <div
                                    v-for="(item, idx) in props.topPurposes"
                                    :key="idx"
                                    class="space-y-1"
                                >
                                    <div
                                        class="flex items-center justify-between text-xs"
                                    >
                                        <span
                                            class="max-w-xs truncate font-semibold text-slate-800 sm:max-w-md 2xl:max-w-xl"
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
                                            :style="{
                                                width: item.percentage + '%',
                                            }"
                                        ></div>
                                    </div>
                                </div>
                            </div>
                            <div v-else class="space-y-3.5">
                                <div class="space-y-1">
                                    <div
                                        class="flex items-center justify-between text-xs"
                                    >
                                        <span
                                            class="font-semibold text-slate-800"
                                            >Akses Internet & Komputer
                                            Layanan</span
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
                                    <div
                                        class="flex items-center justify-between text-xs"
                                    >
                                        <span
                                            class="font-semibold text-slate-800"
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
                                    <div
                                        class="flex items-center justify-between text-xs"
                                    >
                                        <span
                                            class="font-semibold text-slate-800"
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

                        <!-- Top 5 Asal Instansi / Sekolah / Kecamatan -->
                        <div
                            class="rounded-2xl border border-slate-200 bg-white p-5 shadow-2xs"
                        >
                            <div class="mb-4 flex items-center justify-between">
                                <div>
                                    <h4
                                        class="text-sm font-bold text-slate-900"
                                    >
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
                                    <div
                                        class="flex min-w-0 items-center gap-2.5"
                                    >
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
                                        <span
                                            class="text-xs font-bold text-slate-800"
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
                                        <span
                                            class="text-xs font-bold text-slate-800"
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
                                        <span
                                            class="text-xs font-bold text-slate-800"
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
                </div>

                <!-- STATISTIK CEPAT KHUSUS DATA LOG (Hanya Tampil saat adminTab === 'logs') -->
                <div
                    v-show="adminTab === 'logs'"
                    class="grid animate-in grid-cols-2 gap-3 duration-200 fade-in sm:grid-cols-4 sm:gap-4"
                >
                    <div
                        class="rounded-2xl border border-slate-200 bg-white p-4.5 shadow-2xs"
                    >
                        <div class="flex items-center justify-between">
                            <span
                                class="text-[11px] font-bold tracking-wider text-slate-500 uppercase"
                                >Total Kunjungan</span
                            >
                            <div
                                class="flex h-8 w-8 items-center justify-center rounded-xl bg-blue-50 text-blue-600"
                            >
                                <i class="fa-solid fa-users text-sm"></i>
                            </div>
                        </div>
                        <div class="mt-2 flex items-baseline gap-2">
                            <span class="text-2xl font-black text-slate-900">{{
                                localGuestLogs.length
                            }}</span>
                            <span class="text-[11px] font-medium text-slate-400"
                                >Tercatat</span
                            >
                        </div>
                        <p class="mt-1 truncate text-[11px] text-slate-500">
                            Semua data riwayat log
                        </p>
                    </div>

                    <div
                        class="rounded-2xl border border-emerald-200/80 bg-white p-4.5 shadow-2xs"
                    >
                        <div class="flex items-center justify-between">
                            <span
                                class="text-[11px] font-bold tracking-wider text-emerald-700 uppercase"
                                >Sedang di Ruangan</span
                            >
                            <div
                                class="relative flex h-8 w-8 items-center justify-center rounded-xl bg-emerald-50 text-emerald-600"
                            >
                                <i
                                    class="fa-solid fa-person-walking text-sm"
                                ></i>
                                <span
                                    v-if="activeVisitorsCount > 0"
                                    class="absolute -top-0.5 -right-0.5 flex h-2.5 w-2.5"
                                >
                                    <span
                                        class="absolute inline-flex h-full w-full animate-ping rounded-full bg-emerald-400 opacity-75"
                                    ></span>
                                    <span
                                        class="relative inline-flex h-2.5 w-2.5 rounded-full bg-emerald-500"
                                    ></span>
                                </span>
                            </div>
                        </div>
                        <div class="mt-2 flex items-baseline gap-2">
                            <span
                                class="text-2xl font-black text-emerald-700"
                                >{{ activeVisitorsCount }}</span
                            >
                            <span class="text-[11px] font-bold text-emerald-600"
                                >Aktif</span
                            >
                        </div>
                        <p class="mt-1 truncate text-[11px] text-emerald-600">
                            Belum check-out
                        </p>
                    </div>

                    <div
                        class="rounded-2xl border border-slate-200 bg-white p-4.5 shadow-2xs"
                    >
                        <div class="flex items-center justify-between">
                            <span
                                class="text-[11px] font-bold tracking-wider text-slate-500 uppercase"
                                >Selesai Berkunjung</span
                            >
                            <div
                                class="flex h-8 w-8 items-center justify-center rounded-xl bg-slate-100 text-slate-600"
                            >
                                <i
                                    class="fa-solid fa-circle-check text-sm text-slate-500"
                                ></i>
                            </div>
                        </div>
                        <div class="mt-2 flex items-baseline gap-2">
                            <span class="text-2xl font-black text-slate-800">{{
                                localGuestLogs.filter((l) => !l.is_active)
                                    .length
                            }}</span>
                            <span class="text-[11px] font-medium text-slate-400"
                                >Selesai</span
                            >
                        </div>
                        <p class="mt-1 truncate text-[11px] text-slate-500">
                            Sudah check-out
                        </p>
                    </div>

                    <div
                        class="rounded-2xl border border-indigo-200/80 bg-white p-4.5 shadow-2xs"
                    >
                        <div class="flex items-center justify-between">
                            <span
                                class="text-[11px] font-bold tracking-wider text-indigo-700 uppercase"
                                >Kanal Masuk</span
                            >
                            <div
                                class="flex h-8 w-8 items-center justify-center rounded-xl bg-indigo-50 text-indigo-600"
                            >
                                <i class="fa-solid fa-chart-pie text-sm"></i>
                            </div>
                        </div>
                        <div
                            class="mt-2 flex flex-wrap items-center gap-1.5 text-xs"
                        >
                            <span
                                class="inline-flex items-center gap-1 rounded-md border border-emerald-200 bg-emerald-50 px-2 py-0.5 text-[11px] font-bold text-emerald-700"
                                title="Google Form"
                            >
                                <i class="fa-brands fa-google text-[10px]"></i>
                                {{
                                    localGuestLogs.filter(
                                        (l) => l.entry_method === 'google_form',
                                    ).length
                                }}
                            </span>
                            <span
                                class="inline-flex items-center gap-1 rounded-md border border-blue-200 bg-blue-50 px-2 py-0.5 text-[11px] font-bold text-blue-700"
                                title="Scan QR Code"
                            >
                                <i class="fa-solid fa-qrcode text-[10px]"></i>
                                {{
                                    localGuestLogs.filter(
                                        (l) => l.entry_method === 'qr_scan',
                                    ).length
                                }}
                            </span>
                            <span
                                class="inline-flex items-center gap-1 rounded-md border border-slate-200 bg-slate-100 px-2 py-0.5 text-[11px] font-bold text-slate-700"
                                title="Input Manual"
                            >
                                <i class="fa-solid fa-user-pen text-[10px]"></i>
                                {{
                                    localGuestLogs.filter(
                                        (l) =>
                                            l.entry_method === 'manual_admin',
                                    ).length
                                }}
                            </span>
                        </div>
                        <p class="mt-1 truncate text-[11px] text-indigo-600">
                            Distribusi metode pendaftaran
                        </p>
                    </div>
                </div>

                <!-- SUB-VIEW B: TABEL LOG BUKU TAMU LENGKAP -->
                <div
                    v-show="adminTab === 'dashboard' || adminTab === 'logs'"
                    class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-2xs transition-all"
                >
                    <!-- 1. Header Card Tabel -->
                    <div
                        class="flex flex-col justify-between gap-4 border-b border-slate-200/90 bg-white p-5 lg:flex-row lg:items-center"
                    >
                        <div>
                            <div class="flex items-center gap-2.5">
                                <div
                                    class="flex h-9 w-9 items-center justify-center rounded-xl bg-blue-50 text-blue-600"
                                >
                                    <i
                                        class="fa-solid fa-table-list text-sm"
                                    ></i>
                                </div>
                                <div>
                                    <h3
                                        class="text-base font-extrabold text-slate-900"
                                    >
                                        Data Log Kunjungan Real-Time
                                    </h3>
                                    <p class="text-xs text-slate-500">
                                        Rekapitulasi otomatis pengunjung hasil
                                        scan QR Code, Google Form, dan input
                                        manual petugas
                                    </p>
                                </div>
                            </div>
                        </div>

                        <!-- Tombol Aksi Cepat Tabel -->
                        <div class="flex flex-wrap items-center gap-2">
                            <!-- Live Auto-Sync Status Badge -->
                            <div
                                class="inline-flex items-center gap-2 rounded-xl border border-emerald-300 bg-emerald-50 px-3 py-1.5 text-xs font-bold text-emerald-800 shadow-2xs"
                            >
                                <span class="relative flex h-2.5 w-2.5">
                                    <span
                                        class="absolute inline-flex h-full w-full animate-ping rounded-full bg-emerald-400 opacity-75"
                                    ></span>
                                    <span
                                        class="relative inline-flex h-2.5 w-2.5 rounded-full bg-emerald-600"
                                    ></span>
                                </span>
                                <span class="hidden sm:inline"
                                    >Auto-Sync G-Form Aktif</span
                                >
                                <span class="sm:hidden">Auto-Sync</span>
                                <button
                                    type="button"
                                    @click="runAutoSync(true)"
                                    :disabled="isAutoSyncing"
                                    class="ml-0.5 rounded-md p-1 text-emerald-700 transition hover:bg-emerald-200/60 hover:text-emerald-950 active:scale-90"
                                    title="Tarik & Cek Tanggapan Google Form Sekarang"
                                >
                                    <i
                                        class="fa-solid fa-arrows-rotate"
                                        :class="{
                                            'animate-spin': isAutoSyncing,
                                        }"
                                    ></i>
                                </button>
                            </div>

                            <button
                                v-if="activeVisitorsCount > 0"
                                type="button"
                                @click="handleCheckoutAll"
                                class="inline-flex items-center gap-1.5 rounded-xl bg-gradient-to-r from-amber-500 to-amber-600 px-3.5 py-2 text-xs font-bold text-white shadow-xs transition hover:from-amber-600 hover:to-amber-700 active:scale-95"
                                title="Check-Out Sekaligus Semua Pengunjung Aktif di Ruangan"
                            >
                                <i class="fa-solid fa-right-from-bracket"></i>
                                <span
                                    >Check-Out Semua ({{
                                        activeVisitorsCount
                                    }})</span
                                >
                            </button>

                            <button
                                type="button"
                                @click="quickTestGoogleForm('referensi')"
                                class="inline-flex items-center gap-1.5 rounded-xl bg-gradient-to-r from-emerald-600 to-teal-700 px-3.5 py-2 text-xs font-bold text-white shadow-xs transition hover:from-emerald-700 hover:to-teal-800 active:scale-95"
                                title="Kirim data uji coba simulasi Google Form langsung ke tabel ini"
                            >
                                <i class="fa-solid fa-flask-vial"></i>
                                <span>Tes Respon G-Form</span>
                            </button>

                            <button
                                type="button"
                                @click="adminTab = 'gform'"
                                class="inline-flex items-center gap-1.5 rounded-xl border border-emerald-300 bg-emerald-50 px-3.5 py-2 text-xs font-bold text-emerald-800 shadow-2xs transition hover:bg-emerald-100"
                                title="Buka Pengaturan & Panduan Integrasi Google Form"
                            >
                                <i
                                    class="fa-brands fa-google text-emerald-600"
                                ></i>
                                <span>Integrasi G-Form</span>
                            </button>

                            <button
                                type="button"
                                @click="openClearAllModal"
                                :disabled="localGuestLogs.length === 0"
                                class="inline-flex items-center gap-1.5 rounded-xl border border-rose-200 bg-rose-50/80 px-3.5 py-2 text-xs font-semibold text-rose-700 shadow-2xs transition hover:border-rose-300 hover:bg-rose-100 hover:text-rose-900 active:scale-95 disabled:cursor-not-allowed disabled:opacity-40 disabled:hover:bg-rose-50/80"
                                title="Kosongkan seluruh data responden kunjungan secara permanen"
                            >
                                <i
                                    class="fa-solid fa-trash-can text-rose-500"
                                ></i>
                                <span>Kosongkan Log</span>
                            </button>
                        </div>
                    </div>

                    <!-- 2. Filter & Toolbar Bar Modern -->
                    <div class="border-b border-slate-200 bg-slate-50/70 p-4">
                        <div
                            class="flex flex-col gap-3 lg:flex-row lg:items-center lg:justify-between"
                        >
                            <!-- Input Pencarian -->
                            <div
                                class="relative w-full lg:max-w-sm xl:max-w-md"
                            >
                                <i
                                    class="fa-solid fa-magnifying-glass absolute top-1/2 left-3 -translate-y-1/2 text-xs text-slate-400"
                                ></i>
                                <input
                                    type="text"
                                    v-model="searchQuery"
                                    placeholder="Cari nama, instansi, keperluan, kode..."
                                    class="w-full rounded-xl border border-slate-200 bg-white py-2 pr-8 pl-8 text-xs font-medium text-slate-800 shadow-2xs transition outline-none placeholder:text-slate-400 focus:border-blue-500 focus:ring-2 focus:ring-blue-100"
                                />
                                <button
                                    v-if="searchQuery"
                                    type="button"
                                    @click="searchQuery = ''"
                                    class="absolute top-1/2 right-2.5 -translate-y-1/2 p-0.5 text-slate-400 hover:text-slate-600"
                                    title="Hapus pencarian"
                                >
                                    <i
                                        class="fa-solid fa-circle-xmark text-xs"
                                    ></i>
                                </button>
                            </div>

                            <!-- Dropdown Filter Multi-Parameter -->
                            <div
                                class="flex flex-wrap items-center gap-2 text-xs"
                            >
                                <!-- Filter Ruangan -->
                                <select
                                    v-model="filterRoom"
                                    class="rounded-xl border border-slate-200 bg-white px-3 py-2 font-medium text-slate-700 shadow-2xs transition outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100"
                                >
                                    <option value="all">Semua Ruangan</option>
                                    <option value="referensi">
                                        Ruang Referensi
                                    </option>
                                    <option value="tik">Ruangan TIK</option>
                                </select>

                                <!-- Filter Kategori -->
                                <select
                                    v-model="filterCategory"
                                    class="rounded-xl border border-slate-200 bg-white px-3 py-2 font-medium text-slate-700 shadow-2xs transition outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100"
                                >
                                    <option value="all">Semua Kategori</option>
                                    <option value="Pelajar">Pelajar</option>
                                    <option value="Mahasiswa">Mahasiswa</option>
                                    <option value="ASN/Pegawai">
                                        ASN / Pegawai
                                    </option>
                                    <option value="Umum">Umum</option>
                                </select>

                                <!-- Filter Status -->
                                <select
                                    v-model="filterStatus"
                                    class="rounded-xl border border-slate-200 bg-white px-3 py-2 font-medium text-slate-700 shadow-2xs transition outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100"
                                >
                                    <option value="all">Semua Status</option>
                                    <option value="active">
                                        Sedang di Ruangan
                                    </option>
                                    <option value="completed">
                                        Sudah Check-Out
                                    </option>
                                </select>

                                <!-- Filter Metode -->
                                <select
                                    v-model="filterMethod"
                                    class="rounded-xl border border-slate-200 bg-white px-3 py-2 font-medium text-slate-700 shadow-2xs transition outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100"
                                >
                                    <option value="all">Semua Metode</option>
                                    <option value="google_form">
                                        Google Form
                                    </option>
                                    <option value="qr_scan">
                                        Scan QR Code
                                    </option>
                                    <option value="manual_admin">
                                        Manual Petugas
                                    </option>
                                </select>

                                <!-- Tombol Reset Filter -->
                                <button
                                    v-if="hasActiveFilters"
                                    type="button"
                                    @click="resetFilters"
                                    class="inline-flex items-center gap-1.5 rounded-xl border border-rose-200 bg-rose-50 px-3 py-2 font-bold text-rose-700 shadow-2xs transition hover:bg-rose-100 active:scale-95"
                                    title="Bersihkan semua kriteria filter dan pencarian"
                                >
                                    <i class="fa-solid fa-rotate-left"></i>
                                    <span>Reset Filter</span>
                                </button>

                                <!-- Dropdown Jumlah Data Per Halaman -->
                                <div
                                    class="ml-auto flex items-center gap-1.5 pl-2 text-slate-500"
                                >
                                    <span class="text-[11px] whitespace-nowrap"
                                        >Baris:</span
                                    >
                                    <select
                                        v-model.number="perPage"
                                        class="rounded-xl border border-slate-200 bg-white px-2.5 py-1.5 text-xs font-semibold text-slate-700 shadow-2xs outline-none focus:border-blue-500"
                                    >
                                        <option :value="10">10</option>
                                        <option :value="25">25</option>
                                        <option :value="50">50</option>
                                        <option :value="0">Semua</option>
                                    </select>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- 3. Tabel Data Pemustaka Responsif -->
                    <div class="overflow-x-auto">
                        <table
                            class="w-full border-collapse text-left text-xs sm:text-sm"
                        >
                            <thead>
                                <tr
                                    class="border-b border-slate-200 bg-slate-100/70 text-[11px] font-extrabold tracking-wider text-slate-600 uppercase"
                                >
                                    <th class="w-14 px-4 py-3.5 text-center">
                                        No
                                    </th>
                                    <th class="px-4 py-3.5">Waktu</th>
                                    <th class="px-4 py-3.5">Pemustaka</th>
                                    <th class="px-4 py-3.5">Kategori & Asal</th>
                                    <th class="px-4 py-3.5">
                                        Ruangan & Keperluan
                                    </th>
                                    <th class="px-4 py-3.5">Metode</th>
                                    <th class="px-4 py-3.5 text-right">
                                        Status & Aksi
                                    </th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100">
                                <!-- Keadaan Kosong (Empty State) -->
                                <tr v-if="filteredGuestLogs.length === 0">
                                    <td colspan="7" class="py-16 text-center">
                                        <div
                                            class="mx-auto mb-3 flex h-16 w-16 items-center justify-center rounded-2xl bg-slate-100 text-2xl text-slate-400 shadow-inner"
                                        >
                                            <i class="fa-solid fa-inbox"></i>
                                        </div>
                                        <h4
                                            class="text-sm font-bold text-slate-800"
                                        >
                                            Tidak ada data pengunjung yang cocok
                                        </h4>
                                        <p
                                            class="mx-auto mt-1 max-w-sm text-xs text-slate-500"
                                        >
                                            Coba sesuaikan kata kunci pencarian
                                            atau ubah kriteria filter ruangan,
                                            kategori, atau metode masuk.
                                        </p>
                                        <button
                                            v-if="hasActiveFilters"
                                            type="button"
                                            @click="resetFilters"
                                            class="mt-4 inline-flex items-center gap-1.5 rounded-xl bg-blue-600 px-4 py-2 text-xs font-bold text-white shadow-sm transition hover:bg-blue-700"
                                        >
                                            <i
                                                class="fa-solid fa-rotate-left"
                                            ></i>
                                            <span>Kembalikan Semua Data</span>
                                        </button>
                                    </td>
                                </tr>

                                <!-- Baris Data Log -->
                                <tr
                                    v-for="(log, idx) in paginatedGuestLogs"
                                    :key="log.id"
                                    class="group transition hover:bg-blue-50/40"
                                >
                                    <!-- No / Index -->
                                    <td
                                        class="px-4 py-4 text-center font-mono text-xs text-slate-400"
                                    >
                                        {{
                                            perPage > 0
                                                ? (currentPage - 1) * perPage +
                                                  idx +
                                                  1
                                                : idx + 1
                                        }}
                                    </td>

                                    <!-- Waktu Masuk & Keluar -->
                                    <td class="px-4 py-4 whitespace-nowrap">
                                        <div class="flex items-center gap-2">
                                            <div
                                                class="flex h-8 w-8 shrink-0 items-center justify-center rounded-lg bg-slate-100 text-xs font-bold text-slate-600"
                                            >
                                                <i
                                                    class="fa-regular fa-clock"
                                                ></i>
                                            </div>
                                            <div>
                                                <span
                                                    class="block text-sm leading-tight font-bold text-slate-900"
                                                >
                                                    {{ log.check_in }}
                                                    <span
                                                        class="text-[10px] font-medium text-slate-500"
                                                        >WIB</span
                                                    >
                                                </span>
                                                <span
                                                    class="block text-[10px] text-slate-500"
                                                >
                                                    {{
                                                        log.check_in_full
                                                            ? log.check_in_full.split(
                                                                  ',',
                                                              )[0]
                                                            : 'Hari ini'
                                                    }}
                                                </span>
                                                <span
                                                    class="mt-0.5 inline-block font-mono text-[10px] font-semibold text-blue-600"
                                                >
                                                    #{{ log.log_code }}
                                                </span>
                                            </div>
                                        </div>
                                    </td>

                                    <!-- Nama Pengunjung & Identitas -->
                                    <td class="px-4 py-4">
                                        <div class="flex items-center gap-3">
                                            <!-- Avatar Inisial Bulat -->
                                            <div
                                                :class="[
                                                    'flex h-9 w-9 shrink-0 items-center justify-center rounded-full text-xs font-extrabold shadow-2xs',
                                                    getAvatarBgClass(
                                                        log.category,
                                                    ),
                                                ]"
                                            >
                                                {{
                                                    getInitials(
                                                        log.visitor_name,
                                                    )
                                                }}
                                            </div>
                                            <div class="min-w-0">
                                                <button
                                                    type="button"
                                                    @click="viewLogDetail(log)"
                                                    class="block max-w-[260px] truncate text-left text-sm font-bold text-slate-900 transition hover:text-blue-600 lg:max-w-xs xl:max-w-sm 2xl:max-w-md"
                                                    :title="log.visitor_name"
                                                >
                                                    {{ log.visitor_name }}
                                                </button>
                                                <div
                                                    class="mt-0.5 flex flex-wrap items-center gap-2 text-[11px]"
                                                >
                                                    <span
                                                        v-if="log.member_number"
                                                        class="inline-flex items-center gap-1 rounded-md border border-blue-200 bg-blue-50 px-1.5 py-0.5 font-mono text-[10px] font-semibold text-blue-700"
                                                        :title="
                                                            'Anggota / No. Anggota: ' +
                                                            log.member_number
                                                        "
                                                    >
                                                        <i
                                                            class="fa-solid fa-id-card text-[10px]"
                                                        ></i>
                                                        <span>{{
                                                            log.member_number
                                                        }}</span>
                                                    </span>
                                                    <span
                                                        v-else
                                                        class="text-[10px] text-slate-400"
                                                        >Non-Anggota</span
                                                    >

                                                    <span
                                                        v-if="log.phone_number"
                                                        class="inline-flex items-center gap-1 text-[10px] font-medium text-emerald-700"
                                                        :title="
                                                            'No. Telp/WA: ' +
                                                            log.phone_number
                                                        "
                                                    >
                                                        <i
                                                            class="fa-brands fa-whatsapp text-emerald-600"
                                                        ></i>
                                                        <span>{{
                                                            log.phone_number
                                                        }}</span>
                                                    </span>
                                                </div>
                                            </div>
                                        </div>
                                    </td>

                                    <!-- Kategori & Instansi -->
                                    <td class="px-4 py-4">
                                        <span
                                            :class="[
                                                'inline-flex items-center gap-1 rounded-lg px-2.5 py-1 text-[11px] font-bold shadow-2xs',
                                                getCategoryBadgeClass(
                                                    log.category,
                                                ),
                                            ]"
                                        >
                                            {{ log.category }}
                                        </span>
                                        <p
                                            class="mt-1 flex max-w-[220px] items-center gap-1 truncate text-xs text-slate-600 lg:max-w-xs xl:max-w-sm"
                                            :title="log.institution_or_district"
                                        >
                                            <i
                                                class="fa-regular fa-building shrink-0 text-[10px] text-slate-400"
                                            ></i>
                                            <span class="truncate">{{
                                                log.institution_or_district
                                            }}</span>
                                        </p>
                                    </td>

                                    <!-- Ruangan & Keperluan -->
                                    <td class="px-4 py-4">
                                        <div class="space-y-1">
                                            <span
                                                v-if="
                                                    log.room_slug ===
                                                    'referensi'
                                                "
                                                class="inline-flex items-center gap-1.5 rounded-lg border border-blue-200 bg-blue-50/90 px-2.5 py-0.5 text-[11px] font-bold text-blue-700"
                                            >
                                                <i
                                                    class="fa-solid fa-book-open-reader text-[10px]"
                                                ></i>
                                                <span>Referensi</span>
                                            </span>
                                            <span
                                                v-else
                                                class="inline-flex items-center gap-1.5 rounded-lg border border-emerald-200 bg-emerald-50/90 px-2.5 py-0.5 text-[11px] font-bold text-emerald-700"
                                            >
                                                <i
                                                    class="fa-solid fa-computer text-[10px]"
                                                ></i>
                                                <span>Ruangan TIK</span>
                                            </span>
                                            <p
                                                class="max-w-[260px] truncate text-xs text-slate-600 lg:max-w-sm xl:max-w-md 2xl:max-w-lg"
                                                :title="log.purpose"
                                            >
                                                {{ log.purpose }}
                                            </p>
                                        </div>
                                    </td>

                                    <!-- Metode Entri -->
                                    <td class="px-4 py-4 whitespace-nowrap">
                                        <span
                                            v-if="
                                                log.entry_method ===
                                                'google_form'
                                            "
                                            class="inline-flex items-center gap-1.5 rounded-full border border-emerald-200 bg-emerald-50 px-2.5 py-1 text-[11px] font-bold text-emerald-800 shadow-2xs"
                                        >
                                            <i
                                                class="fa-brands fa-google text-xs text-emerald-600"
                                            ></i>
                                            <span>Google Form</span>
                                        </span>
                                        <span
                                            v-else-if="
                                                log.entry_method === 'qr_scan'
                                            "
                                            class="inline-flex items-center gap-1.5 rounded-full border border-blue-200 bg-blue-50 px-2.5 py-1 text-[11px] font-bold text-blue-700 shadow-2xs"
                                        >
                                            <i
                                                class="fa-solid fa-qrcode text-xs text-blue-600"
                                            ></i>
                                            <span>Scan QR</span>
                                        </span>
                                        <span
                                            v-else
                                            class="inline-flex items-center gap-1.5 rounded-full border border-amber-200 bg-amber-50 px-2.5 py-1 text-[11px] font-bold text-amber-800 shadow-2xs"
                                        >
                                            <i
                                                class="fa-solid fa-user-pen text-xs text-amber-600"
                                            ></i>
                                            <span>Manual</span>
                                        </span>
                                    </td>

                                    <!-- Status / Aksi -->
                                    <td
                                        class="px-4 py-4 text-right whitespace-nowrap"
                                    >
                                        <div
                                            class="inline-flex items-center gap-2"
                                        >
                                            <!-- Tombol Check-Out Jika Aktif -->
                                            <button
                                                v-if="!log.check_out"
                                                type="button"
                                                @click="
                                                    handleCheckout(
                                                        log.id,
                                                        log.visitor_name,
                                                    )
                                                "
                                                class="inline-flex items-center gap-1.5 rounded-xl bg-amber-500 px-3 py-1.5 text-xs font-bold text-white shadow-xs transition hover:bg-amber-600 active:scale-95"
                                                title="Tandai pengunjung telah keluar dari ruangan"
                                            >
                                                <i
                                                    class="fa-solid fa-right-from-bracket"
                                                ></i>
                                                <span>Check-Out</span>
                                            </button>

                                            <!-- Badge Jika Sudah Selesai -->
                                            <span
                                                v-else
                                                class="inline-flex items-center gap-1 rounded-lg border border-slate-200 bg-slate-100 px-2.5 py-1 text-[11px] font-semibold text-slate-600"
                                            >
                                                <i
                                                    class="fa-solid fa-circle-check text-emerald-500"
                                                ></i>
                                                <span
                                                    >Keluar
                                                    {{ log.check_out }}
                                                    WIB</span
                                                >
                                            </span>

                                            <!-- Tombol Lihat Detail -->
                                            <button
                                                type="button"
                                                @click="viewLogDetail(log)"
                                                class="inline-flex h-8 w-8 items-center justify-center rounded-xl border border-slate-200 bg-white text-slate-500 shadow-2xs transition hover:border-blue-200 hover:bg-blue-50 hover:text-blue-700"
                                                title="Lihat rincian lengkap pemustaka"
                                            >
                                                <i
                                                    class="fa-regular fa-eye text-xs"
                                                ></i>
                                            </button>
                                        </div>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>

                    <!-- 4. Footer Card: Navigasi Paginasi & Info Data -->
                    <div
                        class="flex flex-col items-center justify-between gap-3 border-t border-slate-200 bg-slate-50/70 p-4 text-xs text-slate-600 sm:flex-row"
                    >
                        <div class="text-center font-medium sm:text-left">
                            <span v-if="filteredGuestLogs.length > 0">
                                Menampilkan
                                <strong>{{
                                    perPage > 0
                                        ? (currentPage - 1) * perPage + 1
                                        : 1
                                }}</strong>
                                sampai
                                <strong>{{
                                    perPage > 0
                                        ? Math.min(
                                              currentPage * perPage,
                                              filteredGuestLogs.length,
                                          )
                                        : filteredGuestLogs.length
                                }}</strong>
                                dari
                                <strong>{{ filteredGuestLogs.length }}</strong>
                                data terfilter
                                <span class="ml-1 text-slate-400"
                                    >({{ localGuestLogs.length }} total
                                    log)</span
                                >
                            </span>
                            <span v-else class="text-slate-400"
                                >Tidak ada data ditampilkan</span
                            >
                        </div>

                        <!-- Kontrol Tombol Halaman (Hanya Tampil Jika perPage > 0 dan data > perPage) -->
                        <div
                            v-if="perPage > 0 && totalPages > 1"
                            class="flex items-center gap-1.5"
                        >
                            <button
                                type="button"
                                @click="currentPage--"
                                :disabled="currentPage === 1"
                                class="inline-flex items-center gap-1 rounded-xl border border-slate-200 bg-white px-3 py-1.5 font-bold text-slate-600 shadow-2xs transition hover:bg-slate-100 disabled:cursor-not-allowed disabled:opacity-40"
                            >
                                <i
                                    class="fa-solid fa-chevron-left text-[10px]"
                                ></i>
                                <span>Sebelumnya</span>
                            </button>

                            <template v-for="(p, i) in displayedPages" :key="i">
                                <span
                                    v-if="p === '...'"
                                    class="px-2 font-bold text-slate-400"
                                    >...</span
                                >
                                <button
                                    v-else
                                    type="button"
                                    @click="currentPage = Number(p)"
                                    :class="[
                                        'h-8 w-8 rounded-xl text-xs font-bold shadow-2xs transition',
                                        currentPage === p
                                            ? 'bg-blue-600 text-white shadow-sm'
                                            : 'border border-slate-200 bg-white text-slate-700 hover:bg-slate-100',
                                    ]"
                                >
                                    {{ p }}
                                </button>
                            </template>

                            <button
                                type="button"
                                @click="currentPage++"
                                :disabled="currentPage === totalPages"
                                class="inline-flex items-center gap-1 rounded-xl border border-slate-200 bg-white px-3 py-1.5 font-bold text-slate-600 shadow-2xs transition hover:bg-slate-100 disabled:cursor-not-allowed disabled:opacity-40"
                            >
                                <span>Selanjutnya</span>
                                <i
                                    class="fa-solid fa-chevron-right text-[10px]"
                                ></i>
                            </button>
                        </div>
                    </div>
                </div>

                <!-- SUB-VIEW C: KELOLA & CETAK QR CODE RUANGAN -->
                <div v-show="adminTab === 'qrcodes'" class="space-y-6">
                    <!-- Banner Penjelasan Integrasi Otomatis Scan QR -->
                    <div
                        class="rounded-2xl border border-blue-200 bg-gradient-to-r from-blue-50/90 to-indigo-50/90 p-5 shadow-sm"
                    >
                        <div class="flex items-start gap-4">
                            <div
                                class="flex h-11 w-11 shrink-0 items-center justify-center rounded-2xl bg-blue-600 text-white shadow-md"
                            >
                                <i class="fa-solid fa-qrcode text-xl"></i>
                            </div>
                            <div
                                class="space-y-2 text-xs text-blue-950 sm:text-sm"
                            >
                                <h4 class="text-base font-bold text-blue-900">
                                    Alur Integrasi Otomatis Scan QR Code Ruangan
                                </h4>
                                <p class="leading-relaxed text-blue-800">
                                    Ketika pengunjung memindai (scan) QR Code di
                                    bawah menggunakan kamera ponsel atau
                                    pemindai QR, tautan akan langsung membuka
                                    <strong
                                        >Formulir Kunjungan Pemustaka</strong
                                    >
                                    dengan ruangan terpilih otomatis. Setelah
                                    pengunjung menekan
                                    <em>Simpan & Check-In</em>, data langsung
                                    masuk secara real-time ke
                                    <strong>Data Log Buku Tamu Lengkap</strong>
                                    dan langsung memperbarui grafik analitik
                                    statistik.
                                </p>
                                <div
                                    class="grid grid-cols-1 gap-2.5 pt-1 text-xs sm:grid-cols-3"
                                >
                                    <div
                                        class="flex items-center gap-2 rounded-xl border border-blue-100 bg-white/80 p-2.5 shadow-2xs"
                                    >
                                        <span
                                            class="flex h-6 w-6 shrink-0 items-center justify-center rounded-lg bg-blue-600 text-xs font-bold text-white"
                                            >1</span
                                        >
                                        <span
                                            >Scan QR di Meja / Pintu
                                            Ruangan</span
                                        >
                                    </div>
                                    <div
                                        class="flex items-center gap-2 rounded-xl border border-blue-100 bg-white/80 p-2.5 shadow-2xs"
                                    >
                                        <span
                                            class="flex h-6 w-6 shrink-0 items-center justify-center rounded-lg bg-emerald-600 text-xs font-bold text-white"
                                            >2</span
                                        >
                                        <span
                                            >Pengunjung Isi Form Data Diri</span
                                        >
                                    </div>
                                    <div
                                        class="flex items-center gap-2 rounded-xl border border-blue-100 bg-white/80 p-2.5 shadow-2xs"
                                    >
                                        <span
                                            class="flex h-6 w-6 shrink-0 items-center justify-center rounded-lg bg-purple-600 text-xs font-bold text-white"
                                            >3</span
                                        >
                                        <span
                                            >Tercatat Real-Time di Data
                                            Log</span
                                        >
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Panel Pemilihan Alamat / Target Server QR Code -->
                    <div
                        class="space-y-3 rounded-2xl border border-slate-200 bg-white p-5 shadow-2xs"
                    >
                        <div
                            class="flex flex-col justify-between gap-3 sm:flex-row sm:items-center"
                        >
                            <div>
                                <h4
                                    class="flex items-center gap-2 text-sm font-bold text-slate-900"
                                >
                                    <i
                                        class="fa-solid fa-network-wired text-blue-600"
                                    ></i>
                                    <span>Target Tautan QR Code Ruangan</span>
                                </h4>
                                <p class="text-xs text-slate-500">
                                    Pilih alamat target yang dimuat ke dalam QR
                                    Code Ruangan Referensi & Ruangan TIK.
                                </p>
                            </div>
                            <div class="flex flex-wrap items-center gap-2">
                                <button
                                    type="button"
                                    @click="qrTargetMode = 'gform'"
                                    :class="[
                                        'flex items-center gap-1.5 rounded-xl px-3.5 py-1.5 text-xs font-bold shadow-xs transition',
                                        qrTargetMode === 'gform'
                                            ? 'bg-gradient-to-r from-emerald-600 to-teal-700 text-white ring-2 ring-emerald-400'
                                            : 'bg-slate-100 text-slate-700 hover:bg-slate-200',
                                    ]"
                                    title="Gunakan Google Form resmi pemustaka"
                                >
                                    <i
                                        class="fa-brands fa-google text-[11px]"
                                        :class="
                                            qrTargetMode === 'gform'
                                                ? 'text-white'
                                                : 'text-emerald-600'
                                        "
                                    ></i>
                                    <span>Google Form (forms.gle)</span>
                                </button>
                                <button
                                    type="button"
                                    @click="qrTargetMode = 'wifi'"
                                    :class="[
                                        'flex items-center gap-1.5 rounded-xl px-3 py-1.5 text-xs font-bold transition',
                                        qrTargetMode === 'wifi'
                                            ? 'bg-blue-600 text-white shadow-xs'
                                            : 'bg-slate-100 text-slate-700 hover:bg-slate-200',
                                    ]"
                                    title="Gunakan IP Wi-Fi ini agar smartphone di jaringan yang sama dapat membuka form internal"
                                >
                                    <i class="fa-solid fa-wifi text-[11px]"></i>
                                    <span
                                        >Wi-Fi HP ({{
                                            props.localWifiUrl || 'IP Lokal'
                                        }})</span
                                    >
                                </button>
                                <button
                                    type="button"
                                    @click="qrTargetMode = 'origin'"
                                    :class="[
                                        'flex items-center gap-1.5 rounded-xl px-3 py-1.5 text-xs font-bold transition',
                                        qrTargetMode === 'origin'
                                            ? 'bg-blue-600 text-white shadow-xs'
                                            : 'bg-slate-100 text-slate-700 hover:bg-slate-200',
                                    ]"
                                    title="Gunakan localhost untuk uji coba langsung di komputer ini"
                                >
                                    <i
                                        class="fa-solid fa-laptop text-[11px]"
                                    ></i>
                                    <span>Komputer Ini</span>
                                </button>
                                <button
                                    type="button"
                                    @click="qrTargetMode = 'official'"
                                    :class="[
                                        'flex items-center gap-1.5 rounded-xl px-3 py-1.5 text-xs font-bold transition',
                                        qrTargetMode === 'official'
                                            ? 'bg-blue-600 text-white shadow-xs'
                                            : 'bg-slate-100 text-slate-700 hover:bg-slate-200',
                                    ]"
                                    title="Gunakan domain resmi untuk mencetak poster gedung"
                                >
                                    <i
                                        class="fa-solid fa-globe text-[11px]"
                                    ></i>
                                    <span>Domain Resmi</span>
                                </button>
                            </div>
                        </div>

                        <div
                            class="flex flex-col justify-between gap-2.5 rounded-xl border border-blue-100 bg-blue-50/70 p-3 text-xs text-blue-950 sm:flex-row sm:items-center"
                        >
                            <div class="flex items-center gap-2 truncate">
                                <span class="shrink-0 font-bold text-blue-900"
                                    >Tautan QR Aktif:</span
                                >
                                <code
                                    class="truncate rounded border border-emerald-200 bg-white px-2.5 py-1 font-mono font-bold text-emerald-700"
                                >
                                    {{ getRoomQrUrl('referensi') }}
                                </code>
                            </div>
                            <span
                                class="inline-flex shrink-0 items-center gap-1 rounded-full bg-emerald-100 px-3 py-0.5 text-[11px] font-bold text-emerald-800"
                            >
                                <i
                                    class="fa-solid fa-circle-check text-emerald-600"
                                ></i>
                                <span
                                    >QR Code Siap Di-Scan Smartphone &
                                    Dicetak</span
                                >
                            </span>
                        </div>

                        <!-- Konfigurasi Google Form Per Ruangan (Bila Mode Google Form Aktif) -->
                        <div
                            v-if="qrTargetMode === 'gform'"
                            class="space-y-3 rounded-xl border border-emerald-300 bg-gradient-to-r from-emerald-50/90 via-teal-50/90 to-emerald-50/90 p-4 text-xs"
                        >
                            <div class="flex items-center justify-between">
                                <div class="flex items-center gap-2">
                                    <div
                                        class="flex h-7 w-7 items-center justify-center rounded-lg bg-emerald-600 text-white shadow-2xs"
                                    >
                                        <i
                                            class="fa-brands fa-google text-xs text-white"
                                        ></i>
                                    </div>
                                    <div>
                                        <h5
                                            class="font-extrabold text-emerald-950"
                                        >
                                            Konfigurasi Tautan Google Formulir
                                            Ruangan
                                        </h5>
                                        <p class="text-[11px] text-emerald-800">
                                            QR Code otomatis membuka form dengan
                                            opsi ruangan terpilih sesuai ruangan
                                            masing-masing.
                                        </p>
                                    </div>
                                </div>
                            </div>

                            <div
                                class="grid grid-cols-1 gap-3 pt-1 md:grid-cols-2"
                            >
                                <!-- Ruang Referensi -->
                                <div
                                    class="space-y-1.5 rounded-xl border border-emerald-200 bg-white p-3 shadow-2xs"
                                >
                                    <div
                                        class="flex items-center justify-between"
                                    >
                                        <label
                                            class="flex items-center gap-1.5 font-bold text-slate-800"
                                        >
                                            <i
                                                class="fa-solid fa-book-open-reader text-blue-600"
                                            ></i>
                                            <span
                                                >Google Form: Ruangan
                                                Referensi</span
                                            >
                                        </label>
                                        <button
                                            type="button"
                                            @click="resetGformRefUrl"
                                            class="text-[10px] font-semibold text-emerald-700 hover:underline"
                                        >
                                            Reset Default
                                        </button>
                                    </div>
                                    <input
                                        v-model="googleFormRefUrl"
                                        type="text"
                                        class="w-full rounded-lg border border-slate-300 px-2.5 py-1.5 font-mono text-xs text-slate-800 focus:border-emerald-500 focus:ring-1 focus:ring-emerald-500"
                                        placeholder="https://docs.google.com/forms/..."
                                    />
                                    <div
                                        class="flex items-center justify-between text-[11px]"
                                    >
                                        <span class="text-slate-500"
                                            >Auto-pilih: Ruang Referensi</span
                                        >
                                        <a
                                            :href="googleFormRefUrl"
                                            target="_blank"
                                            class="inline-flex items-center gap-1 font-bold text-emerald-700 hover:underline"
                                        >
                                            <span>Uji Buka Form</span>
                                            <i
                                                class="fa-solid fa-arrow-up-right-from-square text-[9px]"
                                            ></i>
                                        </a>
                                    </div>
                                </div>

                                <!-- Ruangan TIK -->
                                <div
                                    class="space-y-1.5 rounded-xl border border-emerald-200 bg-white p-3 shadow-2xs"
                                >
                                    <div
                                        class="flex items-center justify-between"
                                    >
                                        <label
                                            class="flex items-center gap-1.5 font-bold text-slate-800"
                                        >
                                            <i
                                                class="fa-solid fa-computer text-emerald-600"
                                            ></i>
                                            <span
                                                >Google Form: Ruangan TIK</span
                                            >
                                        </label>
                                        <button
                                            type="button"
                                            @click="resetGformTikUrl"
                                            class="text-[10px] font-semibold text-emerald-700 hover:underline"
                                        >
                                            Reset Default
                                        </button>
                                    </div>
                                    <input
                                        v-model="googleFormTikUrl"
                                        type="text"
                                        class="w-full rounded-lg border border-slate-300 px-2.5 py-1.5 font-mono text-xs text-slate-800 focus:border-emerald-500 focus:ring-1 focus:ring-emerald-500"
                                        placeholder="https://docs.google.com/forms/..."
                                    />
                                    <div
                                        class="flex items-center justify-between text-[11px]"
                                    >
                                        <span class="text-slate-500"
                                            >Auto-pilih: Ruangan TIK</span
                                        >
                                        <a
                                            :href="googleFormTikUrl"
                                            target="_blank"
                                            class="inline-flex items-center gap-1 font-bold text-emerald-700 hover:underline"
                                        >
                                            <span>Uji Buka Form</span>
                                            <i
                                                class="fa-solid fa-arrow-up-right-from-square text-[9px]"
                                            ></i>
                                        </a>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="grid grid-cols-1 gap-6 lg:grid-cols-2">
                        <!-- QR Ruangan Referensi -->
                        <div
                            class="flex flex-col items-center rounded-2xl border border-slate-200 bg-white p-6 text-center shadow-2xs transition hover:shadow-md sm:p-7 2xl:p-8"
                        >
                            <span
                                class="mb-3 rounded-full bg-blue-100 px-3.5 py-1 text-xs font-bold tracking-wider text-blue-700 uppercase"
                            >
                                Kode Ruangan: REF-01
                            </span>
                            <h3 class="text-xl font-extrabold text-slate-900">
                                RUANGAN REFERENSI
                            </h3>
                            <p class="mb-5 text-xs text-slate-500">
                                Dinas Perpustakaan Daerah Kabupaten Subang
                            </p>

                            <div
                                class="mb-4 flex min-h-[230px] items-center justify-center rounded-2xl border-2 border-blue-600 bg-white p-3.5 shadow-sm"
                            >
                                <img
                                    v-if="qrRefDataUrl"
                                    :src="qrRefDataUrl"
                                    alt="Gambar QR Code Ruangan Referensi"
                                    class="h-[210px] w-[210px] rounded-lg object-contain shadow-2xs"
                                />
                                <canvas
                                    v-show="!qrRefDataUrl"
                                    ref="qrRefCanvas"
                                    class="max-w-full"
                                ></canvas>
                            </div>

                            <p
                                class="mb-5 max-w-full rounded-xl border border-slate-200/80 bg-slate-100 px-4 py-2 font-mono text-xs font-semibold break-all text-slate-700"
                            >
                                {{ getRoomQrUrl('referensi') }}
                            </p>

                            <div
                                class="grid w-full grid-cols-2 gap-2.5 sm:grid-cols-4"
                            >
                                <a
                                    :href="getRoomQrUrl('referensi')"
                                    target="_blank"
                                    class="flex items-center justify-center gap-1.5 rounded-xl bg-gradient-to-r from-emerald-600 to-teal-700 px-3 py-2.5 text-xs font-bold text-white shadow-sm transition hover:from-emerald-700 hover:to-teal-800 active:scale-95"
                                    title="Buka tautan form di tab baru"
                                >
                                    <i
                                        class="fa-solid fa-arrow-up-right-from-square text-[11px]"
                                    ></i>
                                    <span>Buka Form</span>
                                </a>
                                <button
                                    type="button"
                                    @click="testScanAndFill('referensi')"
                                    class="flex items-center justify-center gap-1.5 rounded-xl bg-blue-600 px-3 py-2.5 text-xs font-bold text-white shadow-xs transition hover:bg-blue-700"
                                    title="Buka form buku tamu internal website"
                                >
                                    <i class="fa-solid fa-pen-to-square"></i>
                                    <span>SIM-TAMU</span>
                                </button>
                                <button
                                    type="button"
                                    @click="copyQrLink('referensi')"
                                    class="flex items-center justify-center gap-1.5 rounded-xl border border-slate-200 bg-slate-100 px-3 py-2.5 text-xs font-bold text-slate-700 transition hover:bg-slate-200"
                                    title="Salin tautan QR Code ini"
                                >
                                    <i class="fa-solid fa-copy"></i>
                                    <span>Salin</span>
                                </button>
                                <button
                                    type="button"
                                    @click="
                                        printQRCode(
                                            'Ruangan Referensi',
                                            'referensi',
                                            'REF-01',
                                            '#0f4c81',
                                        )
                                    "
                                    class="flex items-center justify-center gap-1.5 rounded-xl bg-slate-800 px-3 py-2.5 text-xs font-bold text-white transition hover:bg-slate-900"
                                    title="Cetak Poster A4/A5 Resmi"
                                >
                                    <i class="fa-solid fa-print"></i>
                                    <span>Cetak</span>
                                </button>
                            </div>
                        </div>

                        <!-- QR Ruangan TIK -->
                        <div
                            class="flex flex-col items-center rounded-2xl border border-slate-200 bg-white p-6 text-center shadow-2xs transition hover:shadow-md sm:p-7 2xl:p-8"
                        >
                            <span
                                class="mb-3 rounded-full bg-emerald-100 px-3.5 py-1 text-xs font-bold tracking-wider text-emerald-700 uppercase"
                            >
                                Kode Ruangan: TIK-01
                            </span>
                            <h3 class="text-xl font-extrabold text-slate-900">
                                RUANGAN TIK
                            </h3>
                            <p class="mb-5 text-xs text-slate-500">
                                Dinas Perpustakaan Daerah Kabupaten Subang
                            </p>

                            <div
                                class="mb-4 flex min-h-[230px] items-center justify-center rounded-2xl border-2 border-emerald-600 bg-white p-3.5 shadow-sm"
                            >
                                <img
                                    v-if="qrTikDataUrl"
                                    :src="qrTikDataUrl"
                                    alt="Gambar QR Code Ruangan TIK"
                                    class="h-[210px] w-[210px] rounded-lg object-contain shadow-2xs"
                                />
                                <canvas
                                    v-show="!qrTikDataUrl"
                                    ref="qrTikCanvas"
                                    class="max-w-full"
                                ></canvas>
                            </div>

                            <p
                                class="mb-5 max-w-full rounded-xl border border-slate-200/80 bg-slate-100 px-4 py-2 font-mono text-xs font-semibold break-all text-slate-700"
                            >
                                {{ getRoomQrUrl('tik') }}
                            </p>

                            <div
                                class="grid w-full grid-cols-2 gap-2.5 sm:grid-cols-4"
                            >
                                <a
                                    :href="getRoomQrUrl('tik')"
                                    target="_blank"
                                    class="flex items-center justify-center gap-1.5 rounded-xl bg-gradient-to-r from-emerald-600 to-teal-700 px-3 py-2.5 text-xs font-bold text-white shadow-sm transition hover:from-emerald-700 hover:to-teal-800 active:scale-95"
                                    title="Buka tautan form di tab baru"
                                >
                                    <i
                                        class="fa-solid fa-arrow-up-right-from-square text-[11px]"
                                    ></i>
                                    <span>Buka Form</span>
                                </a>
                                <button
                                    type="button"
                                    @click="testScanAndFill('tik')"
                                    class="flex items-center justify-center gap-1.5 rounded-xl bg-emerald-600 px-3 py-2.5 text-xs font-bold text-white shadow-xs transition hover:bg-emerald-700"
                                    title="Buka form buku tamu internal website"
                                >
                                    <i class="fa-solid fa-pen-to-square"></i>
                                    <span>SIM-TAMU</span>
                                </button>
                                <button
                                    type="button"
                                    @click="copyQrLink('tik')"
                                    class="flex items-center justify-center gap-1.5 rounded-xl border border-slate-200 bg-slate-100 px-3 py-2.5 text-xs font-bold text-slate-700 transition hover:bg-slate-200"
                                    title="Salin tautan QR Code ini"
                                >
                                    <i class="fa-solid fa-copy"></i>
                                    <span>Salin</span>
                                </button>
                                <button
                                    type="button"
                                    @click="
                                        printQRCode(
                                            'Ruangan TIK',
                                            'tik',
                                            'TIK-01',
                                            '#059669',
                                        )
                                    "
                                    class="flex items-center justify-center gap-1.5 rounded-xl bg-slate-800 px-3 py-2.5 text-xs font-bold text-white transition hover:bg-slate-900"
                                    title="Cetak Poster A4/A5 Resmi"
                                >
                                    <i class="fa-solid fa-print"></i>
                                    <span>Cetak</span>
                                </button>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- SUB-VIEW D: INTEGRASI GOOGLE FORM & SPREADSHEET -->
                <div v-show="adminTab === 'gform'" class="space-y-6">
                    <!-- Banner Header Status Integrasi -->
                    <div
                        class="rounded-2xl border border-emerald-300 bg-gradient-to-r from-emerald-50 via-teal-50 to-emerald-50 p-5 shadow-sm"
                    >
                        <div
                            class="flex flex-col justify-between gap-4 sm:flex-row sm:items-center"
                        >
                            <div class="flex items-start gap-4">
                                <div
                                    class="flex h-12 w-12 shrink-0 items-center justify-center rounded-2xl bg-emerald-600 text-white shadow-md"
                                >
                                    <i class="fa-brands fa-google text-2xl"></i>
                                </div>
                                <div>
                                    <div class="flex items-center gap-2">
                                        <h3
                                            class="text-base font-extrabold text-emerald-950 sm:text-lg"
                                        >
                                            Integrasi Google Form & Buku Tamu
                                            Lengkap
                                        </h3>
                                        <span
                                            class="inline-flex items-center gap-1 rounded-full bg-emerald-200/70 px-2.5 py-0.5 text-[10px] font-bold text-emerald-900"
                                        >
                                            <span
                                                class="h-1.5 w-1.5 animate-pulse rounded-full bg-emerald-600"
                                            ></span>
                                            Webhook Aktif
                                        </span>
                                    </div>
                                    <p
                                        class="mt-1 max-w-2xl text-xs text-emerald-800"
                                    >
                                        Tanggapan pemustaka dari Google Form
                                        <strong class="break-all"
                                            >({{ googleFormUrl }})</strong
                                        >
                                        otomatis terhubung langsung ke dalam
                                        <strong
                                            >Data Log Buku Tamu Lengkap</strong
                                        >
                                        dan langsung memperbarui grafik
                                        statistik kunjungan.
                                    </p>
                                </div>
                            </div>

                            <!-- Ringkasan Counter -->
                            <div
                                class="flex shrink-0 items-center gap-2 rounded-2xl border border-emerald-200 bg-white p-3 shadow-2xs"
                            >
                                <div class="px-2 text-center">
                                    <span
                                        class="block text-2xl font-black text-emerald-700"
                                    >
                                        {{ props.kpi?.gform_count || 0 }}
                                    </span>
                                    <span
                                        class="text-[10px] font-bold text-slate-500 uppercase"
                                        >Respon G-Form</span
                                    >
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Panel URL & Pengujian Cepat Real-Time -->
                    <div class="grid grid-cols-1 gap-6 lg:grid-cols-2">
                        <!-- Kartu 1: URL Webhook & Tes Kirim Otomatis -->
                        <div
                            class="space-y-4 rounded-2xl border border-slate-200 bg-white p-6 shadow-2xs"
                        >
                            <div
                                class="flex items-center justify-between border-b border-slate-100 pb-3"
                            >
                                <div class="flex items-center gap-2.5">
                                    <div
                                        class="flex h-8 w-8 items-center justify-center rounded-xl bg-blue-100 text-sm text-blue-700"
                                    >
                                        <i class="fa-solid fa-bolt"></i>
                                    </div>
                                    <div>
                                        <h4
                                            class="text-sm font-bold text-slate-900"
                                        >
                                            Alamat Webhook SIM-TAMU
                                        </h4>
                                        <p class="text-[11px] text-slate-500">
                                            Target URL yang menerima data
                                            formulir
                                        </p>
                                    </div>
                                </div>
                                <button
                                    type="button"
                                    @click="copyWebhookUrl"
                                    class="flex items-center gap-1.5 rounded-xl bg-slate-100 px-3 py-1.5 text-xs font-bold text-slate-700 transition hover:bg-slate-200"
                                >
                                    <i class="fa-solid fa-copy"></i>
                                    <span>Salin Webhook</span>
                                </button>
                            </div>

                            <div>
                                <label
                                    class="mb-1 block text-xs font-bold text-slate-600"
                                    >Target Endpoint Webhook (POST):</label
                                >
                                <div
                                    class="flex items-center gap-2 rounded-xl border border-slate-200 bg-slate-50 p-2.5"
                                >
                                    <code
                                        class="flex-1 font-mono text-xs font-bold break-all text-blue-700"
                                    >
                                        {{ webhookEndpointUrl }}
                                    </code>
                                </div>
                                <p class="mt-1 text-[11px] text-slate-400">
                                    Endpoint ini otomatis membaca pertanyaan:
                                    Ruangan, Nama Lengkap, Kategori, Asal
                                    Sekolah/Kecamatan, dan Keperluan.
                                </p>
                            </div>

                            <!-- Form Uji Coba Cepat -->
                            <div
                                class="space-y-3 rounded-xl border border-emerald-100 bg-emerald-50/50 p-4"
                            >
                                <div class="flex items-center justify-between">
                                    <span
                                        class="flex items-center gap-1.5 text-xs font-bold text-emerald-950"
                                    >
                                        <i
                                            class="fa-solid fa-flask-vial text-emerald-600"
                                        ></i>
                                        <span
                                            >Uji Coba Pengiriman Respon Form
                                            (Simulasi)</span
                                        >
                                    </span>
                                    <span
                                        class="rounded-md border border-emerald-200 bg-white px-2 py-0.5 text-[10px] font-bold text-emerald-700 uppercase"
                                        >1-Klik Test</span
                                    >
                                </div>
                                <p
                                    class="text-xs leading-relaxed text-slate-600"
                                >
                                    Kirim data uji coba untuk membuktikan bahwa
                                    respon Google Form langsung masuk dan tampil
                                    di tabel
                                    <strong>Log Buku Tamu</strong> dengan badge
                                    khusus Google Form:
                                </p>

                                <div class="grid grid-cols-2 gap-2">
                                    <button
                                        type="button"
                                        @click="
                                            quickTestGoogleForm('referensi')
                                        "
                                        class="flex items-center justify-center gap-2 rounded-xl bg-blue-600 px-3 py-2.5 text-xs font-bold text-white shadow-xs transition hover:bg-blue-700 active:scale-95"
                                    >
                                        <i
                                            class="fa-solid fa-book-open-reader"
                                        ></i>
                                        <span>Tes Ruang Referensi</span>
                                    </button>
                                    <button
                                        type="button"
                                        @click="quickTestGoogleForm('tik')"
                                        class="flex items-center justify-center gap-2 rounded-xl bg-emerald-600 px-3 py-2.5 text-xs font-bold text-white shadow-xs transition hover:bg-emerald-700 active:scale-95"
                                    >
                                        <i class="fa-solid fa-computer"></i>
                                        <span>Tes Ruangan TIK</span>
                                    </button>
                                </div>
                            </div>

                            <div class="flex items-center justify-between pt-1">
                                <a
                                    :href="googleFormUrl"
                                    target="_blank"
                                    class="inline-flex items-center gap-1.5 text-xs font-bold text-emerald-700 hover:underline"
                                >
                                    <i
                                        class="fa-solid fa-arrow-up-right-from-square text-[10px]"
                                    ></i>
                                    <span>Buka Formulir Google Anda</span>
                                </a>
                                <button
                                    type="button"
                                    @click="adminTab = 'logs'"
                                    class="inline-flex items-center gap-1.5 text-xs font-bold text-blue-600 hover:underline"
                                >
                                    <span>Lihat Data Log Buku Tamu</span>
                                    <i
                                        class="fa-solid fa-arrow-right text-[10px]"
                                    ></i>
                                </button>
                            </div>
                        </div>

                        <!-- Kartu 2: Sinkronisasi Google Spreadsheet (Tarik Data Massal) -->
                        <div
                            class="space-y-4 rounded-2xl border border-slate-200 bg-white p-6 shadow-2xs"
                        >
                            <div
                                class="flex items-center justify-between border-b border-slate-100 pb-3"
                            >
                                <div class="flex items-center gap-2.5">
                                    <div
                                        class="flex h-8 w-8 items-center justify-center rounded-xl bg-teal-100 text-sm text-teal-700"
                                    >
                                        <i class="fa-solid fa-file-csv"></i>
                                    </div>
                                    <div>
                                        <h4
                                            class="text-sm font-bold text-slate-900"
                                        >
                                            Sinkronisasi Tanggapan Spreadsheet
                                        </h4>
                                        <p class="text-[11px] text-slate-500">
                                            Tarik semua jawaban dari Google
                                            Sheets sekaligus
                                        </p>
                                    </div>
                                </div>
                                <span
                                    class="rounded-full border border-teal-200 bg-teal-50 px-2.5 py-0.5 text-[10px] font-bold text-teal-800"
                                >
                                    Otomatis Tanpa Duplikat
                                </span>
                            </div>

                            <form
                                @submit.prevent="submitSyncSheet"
                                class="space-y-3"
                            >
                                <div>
                                    <label
                                        class="mb-1 block text-xs font-bold text-slate-700"
                                    >
                                        URL Spreadsheet / CSV Google Sheet:
                                    </label>
                                    <input
                                        type="url"
                                        v-model="syncSheetForm.sheet_csv_url"
                                        placeholder="https://docs.google.com/spreadsheets/d/.../edit"
                                        class="w-full rounded-xl border border-slate-300 px-3.5 py-2 text-xs outline-none focus:ring-2 focus:ring-emerald-500"
                                    />
                                    <p class="mt-1 text-[10px] text-slate-400">
                                        Cukup tempelkan link Google Sheet
                                        langsung dari browser (pastikan akses:
                                        <em>Siapa saja yang memiliki link</em>).
                                        Sistem akan otomatis mengonversi ke
                                        format CSV.
                                    </p>
                                </div>

                                <div>
                                    <label
                                        class="mb-1 block text-xs font-bold text-slate-700"
                                    >
                                        Atau Salin &amp; Tempel Baris Respon CSV
                                        di Sini:
                                    </label>
                                    <textarea
                                        v-model="syncSheetForm.csv_text"
                                        rows="3"
                                        placeholder="Timestamp,Pilih Ruangan Tujuan *,Nama Lengkap Pengunjung *,Kategori *,Asal Sekolah / Kampus / Kecamatan *,Keperluan Kunjungan *,Kontak / WhatsApp *,Anggota/Non.Anggota (isi apabila anggota)*"
                                        class="w-full rounded-xl border border-slate-300 px-3 py-2 font-mono text-xs outline-none focus:ring-2 focus:ring-emerald-500"
                                    ></textarea>
                                </div>

                                <div class="flex justify-end pt-1">
                                    <button
                                        type="submit"
                                        :disabled="syncSheetForm.processing"
                                        class="flex items-center gap-2 rounded-xl bg-teal-700 px-5 py-2.5 text-xs font-bold text-white shadow-sm transition hover:bg-teal-800 disabled:opacity-50"
                                    >
                                        <i
                                            class="fa-solid fa-arrows-rotate"
                                            :class="{
                                                'animate-spin':
                                                    syncSheetForm.processing,
                                            }"
                                        ></i>
                                        <span>{{
                                            syncSheetForm.processing
                                                ? 'Menyinkronkan...'
                                                : 'Sinkronkan Data Sekarang'
                                        }}</span>
                                    </button>
                                </div>
                            </form>
                        </div>
                    </div>

                    <!-- Kartu 3: Panduan 1 Menit Pemasangan Google Apps Script (Otomatis Masuk Tiap Submit) -->
                    <div
                        class="space-y-4 rounded-2xl border border-slate-200 bg-white p-6 shadow-2xs"
                    >
                        <div
                            class="flex flex-col justify-between gap-3 border-b border-slate-100 pb-4 sm:flex-row sm:items-center"
                        >
                            <div>
                                <h4
                                    class="flex items-center gap-2 text-sm font-bold text-slate-900"
                                >
                                    <i
                                        class="fa-solid fa-code text-blue-600"
                                    ></i>
                                    <span
                                        >Panduan Integrasi Otomatis (Google Apps
                                        Script)</span
                                    >
                                </h4>
                                <p class="text-xs text-slate-500">
                                    Pasang script berikut agar setiap kali
                                    pengunjung menekan tombol
                                    <strong>Kirim</strong> di Google Form,
                                    datanya langsung terkirim secara instan ke
                                    server SIM-TAMU.
                                </p>
                            </div>
                            <button
                                type="button"
                                @click="copyAppsScriptCode"
                                class="flex shrink-0 items-center gap-2 rounded-xl bg-blue-600 px-4 py-2 text-xs font-bold text-white shadow-xs transition hover:bg-blue-700 active:scale-95"
                            >
                                <i class="fa-solid fa-copy"></i>
                                <span>Salin Script Lengkap</span>
                            </button>
                        </div>

                        <!-- 3 Langkah Sederhana -->
                        <div class="grid grid-cols-1 gap-3.5 md:grid-cols-3">
                            <div
                                class="space-y-1.5 rounded-xl border border-blue-100 bg-blue-50/60 p-3.5 text-xs text-blue-950"
                            >
                                <div
                                    class="flex items-center gap-2 font-bold text-blue-900"
                                >
                                    <span
                                        class="flex h-6 w-6 items-center justify-center rounded-full bg-blue-600 text-[11px] text-white"
                                        >1</span
                                    >
                                    <span>Buka Spreadsheet Respon</span>
                                </div>
                                <p
                                    class="text-[11px] leading-relaxed text-blue-800"
                                >
                                    Di Google Form Anda, buka tab
                                    <strong>Jawaban (Responses)</strong> lalu
                                    klik ikon hijau
                                    <strong>Tautkan ke Spreadsheet</strong>.
                                </p>
                            </div>

                            <div
                                class="space-y-1.5 rounded-xl border border-blue-100 bg-blue-50/60 p-3.5 text-xs text-blue-950"
                            >
                                <div
                                    class="flex items-center gap-2 font-bold text-blue-900"
                                >
                                    <span
                                        class="flex h-6 w-6 items-center justify-center rounded-full bg-blue-600 text-[11px] text-white"
                                        >2</span
                                    >
                                    <span>Buka Menu Apps Script</span>
                                </div>
                                <p
                                    class="text-[11px] leading-relaxed text-blue-800"
                                >
                                    Di Google Spreadsheet, klik menu
                                    <strong>Ekstensi &gt; Apps Script</strong>.
                                    Hapus teks default dan tempelkan kode skrip
                                    di bawah ini.
                                </p>
                            </div>

                            <div
                                class="space-y-1.5 rounded-xl border border-blue-100 bg-blue-50/60 p-3.5 text-xs text-blue-950"
                            >
                                <div
                                    class="flex items-center gap-2 font-bold text-blue-900"
                                >
                                    <span
                                        class="flex h-6 w-6 items-center justify-center rounded-full bg-blue-600 text-[11px] text-white"
                                        >3</span
                                    >
                                    <span>Buat Pemicu (Trigger)</span>
                                </div>
                                <p
                                    class="text-[11px] leading-relaxed text-blue-800"
                                >
                                    Klik ikon jam
                                    <strong>Pemicu (Triggers)</strong> di
                                    sebelah kiri &gt;
                                    <em>Tambahkan Pemicu</em> &gt; pilih jenis
                                    acara
                                    <strong>Saat formulir dikirim</strong> &gt;
                                    Simpan. Selesai!
                                </p>
                            </div>
                        </div>

                        <!-- Info Peringatan Google Verification -->
                        <div
                            class="space-y-2 rounded-xl border border-amber-200 bg-amber-50/90 p-4 text-xs text-amber-950"
                        >
                            <div
                                class="flex items-center gap-2 font-bold text-amber-900"
                            >
                                <i
                                    class="fa-solid fa-shield-halved text-amber-600"
                                ></i>
                                <span
                                    >Muncul pesan "Google hasn't verified this
                                    app" (Aplikasi belum diverifikasi)?</span
                                >
                            </div>
                            <p
                                class="text-[11px] leading-relaxed text-amber-900/90"
                            >
                                Ini adalah konfirmasi keamanan standar dari
                                Google karena skrip dibuat mandiri di akun Anda.
                                Caranya sangat mudah:
                            </p>
                            <ol
                                class="list-inside list-decimal space-y-1 pl-1 text-[11px] font-medium text-amber-900"
                            >
                                <li>
                                    Klik link teks
                                    <strong>"Advanced"</strong> (atau
                                    <em>Lanjutan</em>) di pojok kiri bawah
                                    jendela Google.
                                </li>
                                <li>
                                    Klik
                                    <strong
                                        >"Go to [Nama Project] (unsafe)"</strong
                                    >
                                    atau
                                    <em>Buka [Nama Project] (tidak aman)</em>.
                                    (Kata "unsafe" hanya label formal Google
                                    untuk skrip buatan sendiri).
                                </li>
                                <li>
                                    Klik tombol
                                    <strong>"Allow"</strong> (Izinkan). Pemicu
                                    otomatis akan langsung aktif!
                                </li>
                            </ol>
                        </div>

                        <!-- Box Kode Skrip Siap Salin -->
                        <div
                            class="relative overflow-x-auto rounded-xl border border-slate-800 bg-slate-900 p-4 font-mono text-xs text-emerald-400"
                        >
                            <pre
                                class="leading-relaxed"
                            ><code>{{ appsScriptCode }}</code></pre>
                        </div>
                    </div>
                </div>
            </section>
        </div>

        <!-- MODAL POPUP DISPLAY QR CODE SIAP SCAN SMARTPHONE -->
        <div
            v-if="showQrModal"
            class="fixed inset-0 z-50 flex animate-in items-center justify-center bg-slate-950/75 p-4 backdrop-blur-sm duration-200 fade-in"
        >
            <div
                class="w-full max-w-lg overflow-hidden rounded-3xl border border-white/20 bg-white shadow-2xl"
            >
                <!-- Header Modal -->
                <div
                    class="flex items-center justify-between bg-gradient-to-r from-slate-900 via-blue-950 to-slate-900 px-6 py-4.5 text-white"
                >
                    <div class="flex items-center gap-3">
                        <div
                            class="flex h-9 w-9 items-center justify-center rounded-xl bg-cyan-400/20 text-cyan-300"
                        >
                            <i class="fa-solid fa-qrcode text-lg"></i>
                        </div>
                        <div>
                            <h3 class="text-sm font-bold sm:text-base">
                                Scan QR Code Kunjungan Ruangan
                            </h3>
                            <p class="text-xs text-slate-300">
                                Arahkan kamera ponsel Anda langsung ke gambar QR
                                Code
                            </p>
                        </div>
                    </div>
                    <button
                        type="button"
                        @click="showQrModal = false"
                        class="rounded-xl p-1.5 text-slate-400 transition hover:bg-white/10 hover:text-white"
                    >
                        <i class="fa-solid fa-xmark text-lg"></i>
                    </button>
                </div>

                <div class="space-y-4 p-6 text-center">
                    <!-- Tab Pilihan Ruangan -->
                    <div
                        class="grid grid-cols-2 gap-2 rounded-2xl bg-slate-100 p-1.5 shadow-inner"
                    >
                        <button
                            type="button"
                            @click="activeModalRoom = 'referensi'"
                            :class="[
                                'flex items-center justify-center gap-2 rounded-xl px-3 py-2 text-xs font-bold transition-all',
                                activeModalRoom === 'referensi'
                                    ? 'bg-white text-blue-700 shadow-xs ring-1 ring-blue-300'
                                    : 'text-slate-600 hover:text-slate-900',
                            ]"
                        >
                            <i class="fa-solid fa-book-open-reader"></i>
                            <span>Ruang Referensi</span>
                        </button>
                        <button
                            type="button"
                            @click="activeModalRoom = 'tik'"
                            :class="[
                                'flex items-center justify-center gap-2 rounded-xl px-3 py-2 text-xs font-bold transition-all',
                                activeModalRoom === 'tik'
                                    ? 'bg-white text-emerald-700 shadow-xs ring-1 ring-emerald-300'
                                    : 'text-slate-600 hover:text-slate-900',
                            ]"
                        >
                            <i class="fa-solid fa-computer"></i>
                            <span>Ruangan TIK</span>
                        </button>
                    </div>

                    <!-- Label Ruangan Terpilih -->
                    <div class="flex items-center justify-center gap-2">
                        <span
                            :class="[
                                'rounded-full px-3 py-0.5 text-xs font-extrabold tracking-wider uppercase',
                                activeModalRoom === 'referensi'
                                    ? 'border border-blue-200 bg-blue-100 text-blue-800'
                                    : 'border border-emerald-200 bg-emerald-100 text-emerald-800',
                            ]"
                        >
                            {{
                                activeModalRoom === 'referensi'
                                    ? 'KODE: REF-01 • RUANGAN REFERENSI'
                                    : 'KODE: TIK-01 • RUANGAN TIK'
                            }}
                        </span>
                    </div>

                    <!-- Tampilan Gambar QR Code High-Resolution -->
                    <div
                        class="mx-auto flex w-fit items-center justify-center rounded-3xl border-2 bg-white p-3 shadow-md"
                        :class="
                            activeModalRoom === 'referensi'
                                ? 'border-blue-600'
                                : 'border-emerald-600'
                        "
                    >
                        <img
                            v-if="
                                activeModalRoom === 'referensi'
                                    ? qrRefDataUrl
                                    : qrTikDataUrl
                            "
                            :src="
                                activeModalRoom === 'referensi'
                                    ? qrRefDataUrl
                                    : qrTikDataUrl
                            "
                            alt="QR Code Siap Scan"
                            class="h-[220px] w-[220px] rounded-xl object-contain sm:h-[250px] sm:w-[250px]"
                        />
                        <div
                            v-else
                            class="flex h-[220px] w-[220px] items-center justify-center text-xs text-slate-400"
                        >
                            <i
                                class="fa-solid fa-spinner mr-2 animate-spin text-2xl text-blue-600"
                            ></i>
                            <span>Membuat QR Code...</span>
                        </div>
                    </div>

                    <!-- Informasi URL & Petunjuk -->
                    <div class="space-y-1.5">
                        <p class="text-xs font-semibold text-slate-600">
                            Arahkan kamera smartphone ke QR Code di atas untuk
                            membuka formulir:
                        </p>
                        <div
                            class="inline-flex max-w-full items-center gap-2 rounded-xl border border-slate-200 bg-slate-100 px-3.5 py-1.5 font-mono text-xs font-bold text-emerald-700"
                        >
                            <i class="fa-brands fa-google text-emerald-600"></i>
                            <span class="truncate">{{
                                getRoomQrUrl(activeModalRoom)
                            }}</span>
                        </div>
                    </div>

                    <!-- Tombol Aksi Modal -->
                    <div class="grid grid-cols-1 gap-2 pt-2 sm:grid-cols-3">
                        <a
                            :href="getRoomQrUrl(activeModalRoom)"
                            target="_blank"
                            class="flex items-center justify-center gap-2 rounded-xl bg-gradient-to-r from-emerald-600 to-teal-700 px-3 py-2.5 text-xs font-bold text-white shadow-sm transition hover:from-emerald-700 hover:to-teal-800 active:scale-95"
                        >
                            <i
                                class="fa-solid fa-arrow-up-right-from-square text-[11px]"
                            ></i>
                            <span>Buka Form</span>
                        </a>
                        <button
                            type="button"
                            @click="
                                printQRCode(
                                    activeModalRoom === 'referensi'
                                        ? 'Ruangan Referensi'
                                        : 'Ruangan TIK',
                                    activeModalRoom,
                                    activeModalRoom === 'referensi'
                                        ? 'REF-01'
                                        : 'TIK-01',
                                    activeModalRoom === 'referensi'
                                        ? '#0f4c81'
                                        : '#059669',
                                )
                            "
                            class="flex items-center justify-center gap-2 rounded-xl bg-slate-800 px-3 py-2.5 text-xs font-bold text-white shadow-sm transition hover:bg-slate-900 active:scale-95"
                        >
                            <i class="fa-solid fa-print"></i>
                            <span>Cetak Poster</span>
                        </button>
                        <button
                            type="button"
                            @click="
                                testScanAndFill(activeModalRoom);
                                showQrModal = false;
                            "
                            class="flex items-center justify-center gap-2 rounded-xl bg-blue-600 px-3 py-2.5 text-xs font-bold text-white shadow-sm transition hover:bg-blue-700 active:scale-95"
                        >
                            <i class="fa-solid fa-pen-to-square"></i>
                            <span>Form Web</span>
                        </button>
                    </div>
                </div>
            </div>
        </div>

        <!-- MODAL DETAIL LENGKAP PEMUSTAKA -->
        <div
            v-if="showDetailModal && selectedLogDetail"
            class="fixed inset-0 z-50 flex animate-in items-center justify-center bg-slate-950/70 p-4 backdrop-blur-xs duration-200 fade-in"
        >
            <div
                class="w-full max-w-lg overflow-hidden rounded-3xl border border-white/20 bg-white shadow-2xl"
            >
                <!-- Header Modal -->
                <div
                    class="flex items-center justify-between bg-gradient-to-r from-slate-900 via-blue-950 to-slate-900 px-6 py-4.5 text-white"
                >
                    <div class="flex items-center gap-3">
                        <div
                            class="flex h-10 w-10 items-center justify-center rounded-2xl bg-blue-500/20 text-blue-300 ring-1 ring-blue-400/30"
                        >
                            <i class="fa-solid fa-id-card-clip text-lg"></i>
                        </div>
                        <div>
                            <h3 class="text-sm font-bold sm:text-base">
                                Detail Kunjungan Pemustaka
                            </h3>
                            <p class="text-xs text-slate-300">
                                Rincian data resmi buku tamu perpustakaan daerah
                            </p>
                        </div>
                    </div>
                    <button
                        type="button"
                        @click="
                            showDetailModal = false;
                            selectedLogDetail = null;
                        "
                        class="rounded-xl p-1.5 text-slate-400 transition hover:bg-white/10 hover:text-white"
                    >
                        <i class="fa-solid fa-xmark text-lg"></i>
                    </button>
                </div>

                <div class="space-y-5 p-6">
                    <!-- Profil Ringkas -->
                    <div
                        class="flex items-start gap-4 rounded-2xl border border-slate-200/80 bg-slate-50 p-4"
                    >
                        <div
                            :class="[
                                'flex h-14 w-14 shrink-0 items-center justify-center rounded-2xl text-lg font-black shadow-sm',
                                getAvatarBgClass(selectedLogDetail.category),
                            ]"
                        >
                            {{ getInitials(selectedLogDetail.visitor_name) }}
                        </div>
                        <div class="min-w-0 flex-1">
                            <div class="flex flex-wrap items-center gap-2">
                                <h4
                                    class="truncate text-base font-extrabold text-slate-900"
                                >
                                    {{ selectedLogDetail.visitor_name }}
                                </h4>
                                <span
                                    :class="[
                                        'inline-flex items-center gap-1 rounded-md px-2 py-0.5 text-[11px] font-bold',
                                        getCategoryBadgeClass(
                                            selectedLogDetail.category,
                                        ),
                                    ]"
                                >
                                    {{ selectedLogDetail.category }}
                                </span>
                            </div>
                            <p
                                class="mt-1 flex items-center gap-1.5 text-xs text-slate-600"
                            >
                                <i
                                    class="fa-regular fa-building text-slate-400"
                                ></i>
                                <span>{{
                                    selectedLogDetail.institution_or_district
                                }}</span>
                            </p>
                            <p
                                class="mt-0.5 font-mono text-[11px] font-bold text-blue-600"
                            >
                                Kode: #{{ selectedLogDetail.log_code }}
                            </p>
                        </div>
                    </div>

                    <!-- Grid Detail Informasi -->
                    <div class="grid grid-cols-2 gap-3 text-xs">
                        <div
                            class="rounded-xl border border-slate-100 bg-white p-3 shadow-2xs"
                        >
                            <span
                                class="block text-[10px] font-bold tracking-wider text-slate-400 uppercase"
                                >Ruangan</span
                            >
                            <div
                                class="mt-1 flex items-center gap-1.5 font-bold text-slate-800"
                            >
                                <i
                                    :class="
                                        selectedLogDetail.room_slug ===
                                        'referensi'
                                            ? 'fa-solid fa-book-open-reader text-blue-600'
                                            : 'fa-solid fa-computer text-emerald-600'
                                    "
                                ></i>
                                <span>{{
                                    selectedLogDetail.room_slug === 'referensi'
                                        ? 'Ruang Referensi'
                                        : 'Ruangan TIK'
                                }}</span>
                            </div>
                        </div>

                        <div
                            class="rounded-xl border border-slate-100 bg-white p-3 shadow-2xs"
                        >
                            <span
                                class="block text-[10px] font-bold tracking-wider text-slate-400 uppercase"
                                >Metode Entri</span
                            >
                            <div
                                class="mt-1 flex items-center gap-1.5 font-bold text-slate-800"
                            >
                                <i
                                    v-if="
                                        selectedLogDetail.entry_method ===
                                        'google_form'
                                    "
                                    class="fa-brands fa-google text-emerald-600"
                                ></i>
                                <i
                                    v-else-if="
                                        selectedLogDetail.entry_method ===
                                        'qr_scan'
                                    "
                                    class="fa-solid fa-qrcode text-blue-600"
                                ></i>
                                <i
                                    v-else
                                    class="fa-solid fa-user-pen text-amber-600"
                                ></i>
                                <span class="capitalize">{{
                                    selectedLogDetail.entry_method ===
                                    'google_form'
                                        ? 'Google Form'
                                        : selectedLogDetail.entry_method ===
                                            'qr_scan'
                                          ? 'Scan QR Code'
                                          : 'Manual Petugas'
                                }}</span>
                            </div>
                        </div>

                        <div
                            class="rounded-xl border border-slate-100 bg-white p-3 shadow-2xs"
                        >
                            <span
                                class="block text-[10px] font-bold tracking-wider text-slate-400 uppercase"
                                >Waktu Masuk (Check-In)</span
                            >
                            <div class="mt-1 font-bold text-slate-900">
                                <i
                                    class="fa-regular fa-clock mr-1 text-slate-400"
                                ></i>
                                <span>{{
                                    selectedLogDetail.check_in_full ||
                                    selectedLogDetail.check_in
                                }}</span>
                            </div>
                        </div>

                        <div
                            class="rounded-xl border border-slate-100 bg-white p-3 shadow-2xs"
                        >
                            <span
                                class="block text-[10px] font-bold tracking-wider text-slate-400 uppercase"
                                >Waktu Keluar (Check-Out)</span
                            >
                            <div
                                class="mt-1 font-bold"
                                :class="
                                    selectedLogDetail.check_out
                                        ? 'text-slate-900'
                                        : 'text-emerald-600'
                                "
                            >
                                <i
                                    :class="
                                        selectedLogDetail.check_out
                                            ? 'fa-regular fa-circle-check mr-1 text-slate-400'
                                            : 'fa-solid fa-person-walking mr-1 animate-pulse text-emerald-500'
                                    "
                                ></i>
                                <span>{{
                                    selectedLogDetail.check_out
                                        ? selectedLogDetail.check_out + ' WIB'
                                        : 'Sedang di Ruangan'
                                }}</span>
                            </div>
                        </div>

                        <div
                            class="rounded-xl border border-slate-100 bg-white p-3 shadow-2xs"
                        >
                            <span
                                class="block text-[10px] font-bold tracking-wider text-slate-400 uppercase"
                                >Status / Nomor Anggota</span
                            >
                            <div
                                class="mt-1 font-mono font-bold"
                                :class="
                                    selectedLogDetail.member_number
                                        ? 'text-blue-700'
                                        : 'font-sans font-normal text-slate-400'
                                "
                            >
                                {{
                                    selectedLogDetail.member_number ||
                                    'Non-Anggota'
                                }}
                            </div>
                        </div>

                        <div
                            class="rounded-xl border border-slate-100 bg-white p-3 shadow-2xs"
                        >
                            <span
                                class="block text-[10px] font-bold tracking-wider text-slate-400 uppercase"
                                >Kontak / WhatsApp</span
                            >
                            <div
                                class="mt-1 flex items-center justify-between font-bold text-slate-800"
                            >
                                <span
                                    :class="
                                        selectedLogDetail.phone_number
                                            ? 'text-emerald-700'
                                            : 'font-normal text-slate-400'
                                    "
                                >
                                    {{
                                        selectedLogDetail.phone_number ||
                                        'Tidak Dicantumkan'
                                    }}
                                </span>
                                <a
                                    v-if="selectedLogDetail.phone_number"
                                    :href="
                                        'https://wa.me/' +
                                        selectedLogDetail.phone_number.replace(
                                            /[^0-9]/g,
                                            '',
                                        )
                                    "
                                    target="_blank"
                                    class="inline-flex items-center gap-1 text-[11px] font-bold text-emerald-600 hover:text-emerald-800"
                                    title="Hubungi lewat WhatsApp"
                                >
                                    <i
                                        class="fa-brands fa-whatsapp text-sm"
                                    ></i>
                                    <span>Chat WA</span>
                                </a>
                            </div>
                        </div>
                    </div>

                    <!-- Keperluan Kunjungan Lengkap -->
                    <div
                        class="rounded-2xl border border-slate-200/80 bg-slate-50 p-3.5 text-xs"
                    >
                        <span
                            class="mb-1 block text-[10px] font-bold tracking-wider text-slate-400 uppercase"
                            >Keperluan Kunjungan</span
                        >
                        <p class="leading-relaxed font-medium text-slate-800">
                            {{
                                selectedLogDetail.purpose ||
                                'Membaca dan memanfaatkan fasilitas perpustakaan'
                            }}
                        </p>
                    </div>

                    <!-- Tombol Aksi di Modal -->
                    <div
                        class="flex items-center justify-end gap-2.5 border-t border-slate-100 pt-2"
                    >
                        <button
                            v-if="!selectedLogDetail.check_out"
                            type="button"
                            @click="
                                handleCheckout(
                                    selectedLogDetail.id,
                                    selectedLogDetail.visitor_name,
                                );
                                selectedLogDetail.check_out = 'Sekarang';
                                selectedLogDetail.is_active = false;
                            "
                            class="inline-flex items-center gap-2 rounded-xl bg-amber-500 px-4 py-2.5 text-xs font-bold text-white shadow-xs transition hover:bg-amber-600 active:scale-95"
                        >
                            <i class="fa-solid fa-right-from-bracket"></i>
                            <span>Check-Out Sekarang</span>
                        </button>
                        <button
                            type="button"
                            @click="
                                showDetailModal = false;
                                selectedLogDetail = null;
                            "
                            class="rounded-xl border border-slate-200 bg-white px-4 py-2.5 text-xs font-bold text-slate-700 shadow-2xs transition hover:bg-slate-50"
                        >
                            Tutup
                        </button>
                    </div>
                </div>
            </div>
        </div>

        <!-- MODAL INPUT MANUAL PETUGAS (WALK-IN ENTRY) -->
        <div
            v-if="showManualModal"
            class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/60 p-4 backdrop-blur-xs"
        >
            <div
                class="w-full max-w-md overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-2xl"
            >
                <div
                    class="flex items-center justify-between bg-slate-900 px-6 py-4 text-white"
                >
                    <div class="flex items-center gap-2.5">
                        <i class="fa-solid fa-user-pen text-blue-400"></i>
                        <h3 class="text-sm font-bold">
                            Input Buku Tamu Manual (Petugas)
                        </h3>
                    </div>
                    <button
                        type="button"
                        @click="showManualModal = false"
                        class="text-slate-400 transition hover:text-white"
                    >
                        <i class="fa-solid fa-xmark text-lg"></i>
                    </button>
                </div>

                <form @submit.prevent="submitManualEntry" class="space-y-4 p-6">
                    <p
                        class="rounded-xl border border-amber-200 bg-amber-50 p-3 text-xs text-amber-800"
                    >
                        Gunakan formulir ini untuk pengunjung yang tidak membawa
                        smartphone atau mengalami kendala jaringan saat memindai
                        QR Code.
                    </p>

                    <div>
                        <label
                            class="mb-1 block text-xs font-bold text-slate-700"
                            >Pilih Ruangan Tujuan *</label
                        >
                        <select
                            v-model="manualForm.room_slug"
                            class="w-full rounded-xl border border-slate-300 bg-slate-50 px-3.5 py-2.5 text-sm font-semibold outline-none focus:ring-2 focus:ring-blue-500"
                        >
                            <option value="referensi">Ruangan Referensi</option>
                            <option value="tik">Ruangan TIK</option>
                        </select>
                    </div>

                    <div>
                        <label
                            class="mb-1 block text-xs font-bold text-slate-700"
                            >Nama Lengkap Pengunjung *</label
                        >
                        <input
                            type="text"
                            v-model="manualForm.visitor_name"
                            required
                            placeholder="Nama lengkap pengunjung"
                            class="w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-sm outline-none focus:ring-2 focus:ring-blue-500"
                        />
                    </div>

                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label
                                class="mb-1 block text-xs font-bold text-slate-700"
                                >Kategori *</label
                            >
                            <select
                                v-model="manualForm.category"
                                class="w-full rounded-xl border border-slate-300 px-3 py-2.5 text-sm outline-none focus:ring-2 focus:ring-blue-500"
                            >
                                <option value="Pelajar">Pelajar</option>
                                <option value="Mahasiswa">Mahasiswa</option>
                                <option value="ASN/Pegawai">ASN/Pegawai</option>
                                <option value="Umum">Umum</option>
                            </select>
                        </div>
                        <div>
                            <label
                                class="mb-1 block text-xs font-bold text-slate-700"
                                >Anggota / No. Anggota</label
                            >
                            <input
                                type="text"
                                v-model="manualForm.member_number"
                                placeholder="Isi apabila anggota (opsional)"
                                class="w-full rounded-xl border border-slate-300 px-3 py-2.5 text-sm outline-none focus:ring-2 focus:ring-blue-500"
                            />
                        </div>
                    </div>

                    <div>
                        <label
                            class="mb-1 block text-xs font-bold text-slate-700"
                            >Asal Sekolah / Kampus / Kecamatan *</label
                        >
                        <input
                            type="text"
                            v-model="manualForm.institution_or_district"
                            required
                            placeholder="Contoh: SMAN 1 Subang / Kec. Cibogo"
                            class="w-full rounded-xl border border-slate-300 px-3 py-2.5 text-sm outline-none focus:ring-2 focus:ring-blue-500"
                        />
                    </div>

                    <div>
                        <label
                            class="mb-1 block text-xs font-bold text-slate-700"
                            >Keperluan Kunjungan *</label
                        >
                        <input
                            type="text"
                            v-model="manualForm.purpose"
                            required
                            placeholder="Keperluan kunjungan..."
                            class="w-full rounded-xl border border-slate-300 px-3 py-2.5 text-sm outline-none focus:ring-2 focus:ring-blue-500"
                        />
                    </div>

                    <div class="flex justify-end gap-2 pt-2">
                        <button
                            type="button"
                            @click="showManualModal = false"
                            class="rounded-xl border border-slate-200 px-4 py-2.5 text-xs font-bold text-slate-600 hover:bg-slate-50"
                        >
                            Batal
                        </button>
                        <button
                            type="submit"
                            :disabled="manualForm.processing"
                            class="rounded-xl bg-blue-600 px-5 py-2.5 text-xs font-bold text-white shadow-sm hover:bg-blue-700 disabled:opacity-50"
                        >
                            {{
                                manualForm.processing
                                    ? 'Menyimpan...'
                                    : 'Simpan Data Tamu'
                            }}
                        </button>
                    </div>
                </form>
            </div>
        </div>

        <!-- MODAL KONFIRMASI CLEAR ALL RESPONDEN -->
        <div
            v-if="showClearAllModal"
            class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/60 p-4 backdrop-blur-xs"
        >
            <div
                class="w-full max-w-md overflow-hidden rounded-2xl bg-white shadow-2xl transition-all"
            >
                <div
                    class="flex items-center justify-between border-b border-rose-100 bg-gradient-to-r from-rose-50 via-rose-50/60 to-white px-6 py-4"
                >
                    <div class="flex items-center gap-3">
                        <div
                            class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-rose-100 text-rose-600 shadow-2xs"
                        >
                            <i
                                class="fa-solid fa-triangle-exclamation text-lg"
                            ></i>
                        </div>
                        <div>
                            <h3 class="text-base font-bold text-slate-900">
                                Kosongkan Data Responden
                            </h3>
                            <p class="text-xs font-medium text-rose-600">
                                Tindakan ini bersifat permanen
                            </p>
                        </div>
                    </div>
                    <button
                        type="button"
                        @click="showClearAllModal = false"
                        class="rounded-lg p-1.5 text-slate-400 transition hover:bg-slate-100 hover:text-slate-600"
                        title="Tutup dialog"
                    >
                        <i class="fa-solid fa-xmark text-lg"></i>
                    </button>
                </div>

                <div class="space-y-4 p-6">
                    <div
                        class="flex items-start gap-3 rounded-xl border border-amber-200/90 bg-amber-50/80 p-3.5 text-xs text-amber-900 shadow-2xs"
                    >
                        <i
                            class="fa-solid fa-circle-exclamation mt-0.5 shrink-0 text-sm text-amber-600"
                        ></i>
                        <div class="leading-relaxed">
                            Data responden log kunjungan yang dipilih akan
                            dihapus secara permanen dari basis data. Pastikan
                            Anda telah mengunduh arsip laporan (Excel / CSV)
                            jika data masih diperlukan.
                        </div>
                    </div>

                    <div>
                        <label
                            class="mb-2 block text-xs font-bold text-slate-700"
                        >
                            Pilih Lingkup Pembersihan Data:
                        </label>
                        <div class="space-y-2">
                            <label
                                class="flex cursor-pointer items-center justify-between rounded-xl border p-3 transition"
                                :class="
                                    clearScope === 'all'
                                        ? 'border-rose-500 bg-rose-50/50 font-semibold text-rose-950'
                                        : 'border-slate-200 text-slate-700 hover:bg-slate-50'
                                "
                            >
                                <div class="flex items-center gap-2.5">
                                    <input
                                        type="radio"
                                        v-model="clearScope"
                                        value="all"
                                        name="clearScopeOption"
                                        class="h-4 w-4 text-rose-600 focus:ring-rose-500"
                                    />
                                    <span class="text-xs"
                                        >Semua Ruangan (Referensi & TIK)</span
                                    >
                                </div>
                                <span
                                    class="rounded-full bg-slate-200/80 px-2.5 py-0.5 text-[11px] font-bold text-slate-700"
                                >
                                    {{ localGuestLogs.length }} data
                                </span>
                            </label>

                            <label
                                class="flex cursor-pointer items-center justify-between rounded-xl border p-3 transition"
                                :class="
                                    clearScope === 'referensi'
                                        ? 'border-blue-500 bg-blue-50/50 font-semibold text-blue-950'
                                        : 'border-slate-200 text-slate-700 hover:bg-slate-50'
                                "
                            >
                                <div class="flex items-center gap-2.5">
                                    <input
                                        type="radio"
                                        v-model="clearScope"
                                        value="referensi"
                                        name="clearScopeOption"
                                        class="h-4 w-4 text-blue-600 focus:ring-blue-500"
                                    />
                                    <span class="text-xs"
                                        >Khusus Ruang Referensi</span
                                    >
                                </div>
                                <span
                                    class="rounded-full bg-slate-200/80 px-2.5 py-0.5 text-[11px] font-bold text-slate-700"
                                >
                                    {{
                                        localGuestLogs.filter(
                                            (l) => l.room_slug === 'referensi',
                                        ).length
                                    }}
                                    data
                                </span>
                            </label>

                            <label
                                class="flex cursor-pointer items-center justify-between rounded-xl border p-3 transition"
                                :class="
                                    clearScope === 'tik'
                                        ? 'border-purple-500 bg-purple-50/50 font-semibold text-purple-950'
                                        : 'border-slate-200 text-slate-700 hover:bg-slate-50'
                                "
                            >
                                <div class="flex items-center gap-2.5">
                                    <input
                                        type="radio"
                                        v-model="clearScope"
                                        value="tik"
                                        name="clearScopeOption"
                                        class="h-4 w-4 text-purple-600 focus:ring-purple-500"
                                    />
                                    <span class="text-xs"
                                        >Khusus Ruangan TIK</span
                                    >
                                </div>
                                <span
                                    class="rounded-full bg-slate-200/80 px-2.5 py-0.5 text-[11px] font-bold text-slate-700"
                                >
                                    {{
                                        localGuestLogs.filter(
                                            (l) => l.room_slug === 'tik',
                                        ).length
                                    }}
                                    data
                                </span>
                            </label>
                        </div>
                    </div>

                    <div class="flex items-center justify-end gap-2.5 pt-3">
                        <button
                            type="button"
                            @click="showClearAllModal = false"
                            class="rounded-xl border border-slate-200 px-4 py-2 text-xs font-bold text-slate-600 transition hover:bg-slate-50 hover:text-slate-800"
                        >
                            Batal
                        </button>
                        <button
                            type="button"
                            @click="confirmClearAll"
                            :disabled="isClearingLogs || countToClear === 0"
                            class="inline-flex items-center gap-2 rounded-xl bg-gradient-to-r from-rose-600 to-rose-700 px-5 py-2 text-xs font-bold text-white shadow-xs transition hover:from-rose-700 hover:to-rose-800 active:scale-95 disabled:cursor-not-allowed disabled:opacity-50"
                        >
                            <i
                                v-if="isClearingLogs"
                                class="fa-solid fa-spinner animate-spin"
                            ></i>
                            <i v-else class="fa-solid fa-trash-can"></i>
                            <span>{{
                                isClearingLogs
                                    ? 'Menghapus...'
                                    : `Ya, Kosongkan (${countToClear}) Data`
                            }}</span>
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </div>
</template>
