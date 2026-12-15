<script setup lang="ts">
import { computed, onMounted, reactive, ref } from 'vue';

interface Nursery {
    id: number;
    name: string;
    slug: string;
    phone: string | null;
    address: string | null;
    is_active: boolean;
    managers_count: number;
}

interface NurseryVariety {
    id: number;
    fruit_type: string;
    name: string;
    is_active: boolean | null;
    items_count: number;
}

interface ManagerAccount {
    id: number;
    name: string;
    email: string;
    is_active: boolean;
}

interface Page<T> {
    data: T[];
    meta: { current_page: number; last_page: number; total: number };
}

interface Props {
    userName: string;
}

const props = defineProps<Props>();
const emit = defineEmits<{ logout: [] }>();

const path = window.location.pathname;
const nurseryEditMatch = path.match(/^\/app\/admin\/nurseries\/(\d+)\/edit\/?$/);
const isNurseryCreate = path === '/app/admin/nurseries/create';
const isNurseryEdit = nurseryEditMatch !== null;
const isNurseryForm = isNurseryCreate || isNurseryEdit;
const isVarietiesPage = path.startsWith('/app/admin/varieties');
const isVarietyCreate = path === '/app/admin/varieties/create';
const activeSection = computed(() => isVarietiesPage ? 'varieties' : 'nurseries');

const loading = ref(false);
const saving = ref(false);
const errorMessage = ref('');
const successMessage = ref('');
const nurseries = ref<Nursery[]>([]);
const nurseryPage = ref(1);
const nurseryLastPage = ref(1);
const nurseryTotal = ref(0);
const nurserySearch = ref('');
const nurseryStatus = ref<'all' | 'active' | 'inactive'>('all');
const varietyNurseries = ref<Nursery[]>([]);
const nurseryOptionSearch = ref('');
const nurseryOptionsLoading = ref(false);
const selectedNurseryId = ref<number | null>(null);
const nurseryVarieties = ref<NurseryVariety[]>([]);
const varietyPage = ref(1);
const varietyLastPage = ref(1);
const varietyTotal = ref(0);
const varietySearch = ref('');
const varietyListLoading = ref(false);
const fruitTypes = ref<string[]>([]);
const nurseryForm = reactive({
    name: '',
    slug: '',
    phone: '',
    address: '',
    manager: { name: '', email: '', password: '', password_confirmation: '' },
});
const managerAccounts = ref<ManagerAccount[]>([]);
const selectedManagerId = ref<number | null>(null);
const managerForm = reactive({
    name: '',
    email: '',
    password: '',
    password_confirmation: '',
    is_active: true,
});
const varietyForm = reactive({ fruit_type: 'apple', name: '' });
const newFruitType = ref('');

let nurserySearchTimer: ReturnType<typeof setTimeout> | undefined;
let varietySearchTimer: ReturnType<typeof setTimeout> | undefined;
let nurseryRequestId = 0;
let varietyRequestId = 0;

function csrfToken(): string {
    const entry = document.cookie.split('; ').find((cookie) => cookie.startsWith('XSRF-TOKEN='));

    return entry ? decodeURIComponent(entry.slice('XSRF-TOKEN='.length)) : '';
}

async function request<T>(url: string, options: RequestInit = {}): Promise<T> {
    const headers = new Headers(options.headers);
    headers.set('Accept', 'application/json');
    const method = (options.method ?? 'GET').toUpperCase();

    if (['POST', 'PUT', 'PATCH', 'DELETE'].includes(method)) {
        const token = csrfToken();
        if (token) headers.set('X-XSRF-TOKEN', token);
    }

    if (options.body) {
        headers.set('Content-Type', 'application/json');
    }

    const response = await fetch(url, { ...options, headers, credentials: 'same-origin' });
    const payload = response.status === 204 ? null : await response.json().catch(() => null);

    if (!response.ok) {
        const validationMessage = payload?.errors
            ? Object.values(payload.errors as Record<string, string[]>).flat()[0]
            : null;
        throw new Error(validationMessage || payload?.message || 'Kuch gadbad ho gayi. Dobara try karein.');
    }

    return payload as T;
}

function showSuccess(message: string): void {
    successMessage.value = message;
    window.setTimeout(() => {
        if (successMessage.value === message) successMessage.value = '';
    }, 5000);
}

function redirectWithSuccess(message: string, destination: string): void {
    sessionStorage.setItem('superAdminSuccess', message);
    window.location.assign(destination);
}

async function loadNurseries(): Promise<void> {
    const requestId = ++nurseryRequestId;
    loading.value = true;
    errorMessage.value = '';

    try {
        const query = new URLSearchParams({ page: String(nurseryPage.value), per_page: '10' });
        if (nurserySearch.value.trim()) query.set('search', nurserySearch.value.trim());
        if (nurseryStatus.value !== 'all') query.set('is_active', String(nurseryStatus.value === 'active'));
        const result = await request<Page<Nursery>>(`/api/admin/nurseries?${query.toString()}`);

        if (requestId !== nurseryRequestId) return;

        nurseries.value = result.data;
        nurseryPage.value = result.meta.current_page;
        nurseryLastPage.value = result.meta.last_page;
        nurseryTotal.value = result.meta.total;
    } catch (error) {
        if (requestId === nurseryRequestId) {
            errorMessage.value = error instanceof Error ? error.message : 'Nursery list load nahi hui.';
        }
    } finally {
        if (requestId === nurseryRequestId) loading.value = false;
    }
}

function searchNurseries(): void {
    clearTimeout(nurserySearchTimer);
    nurserySearchTimer = setTimeout(() => {
        nurseryPage.value = 1;
        void loadNurseries();
    }, 300);
}

async function changeNurseryPage(nextPage: number): Promise<void> {
    if (loading.value || nextPage < 1 || nextPage > nurseryLastPage.value) return;
    nurseryPage.value = nextPage;
    await loadNurseries();
}

async function toggleNursery(nursery: Nursery): Promise<void> {
    const isActive = !nursery.is_active;
    const prompt = isActive
        ? `${nursery.name} ko active karein?`
        : `${nursery.name} ko pause karein? Owner sign in nahi kar paayega.`;
    if (!window.confirm(prompt)) return;

    saving.value = true;
    errorMessage.value = '';

    try {
        await request(`/api/admin/nurseries/${nursery.id}`, {
            method: 'PATCH',
            body: JSON.stringify({ is_active: isActive }),
        });
        showSuccess(`${nursery.name} ${isActive ? 'active' : 'paused'} hai.`);
        await loadNurseries();
    } catch (error) {
        errorMessage.value = error instanceof Error ? error.message : 'Status update nahi hua.';
    } finally {
        saving.value = false;
    }
}

async function loadNurseryForm(): Promise<void> {
    if (!isNurseryEdit || !nurseryEditMatch) return;
    loading.value = true;
    errorMessage.value = '';

    try {
        const [result, managerResult] = await Promise.all([
            request<{ data: Nursery }>(`/api/admin/nurseries/${nurseryEditMatch[1]}`),
            request<Page<ManagerAccount>>(`/api/admin/nurseries/${nurseryEditMatch[1]}/managers?per_page=100`),
        ]);
        Object.assign(nurseryForm, {
            name: result.data.name,
            slug: result.data.slug,
            phone: result.data.phone ?? '',
            address: result.data.address ?? '',
        });
        managerAccounts.value = managerResult.data;
        if (managerAccounts.value.length > 0) selectManager(managerAccounts.value[0]);
    } catch (error) {
        errorMessage.value = error instanceof Error ? error.message : 'Nursery details load nahi hue.';
    } finally {
        loading.value = false;
    }
}

function selectManager(manager: ManagerAccount): void {
    selectedManagerId.value = manager.id;
    Object.assign(managerForm, {
        name: manager.name,
        email: manager.email,
        password: '',
        password_confirmation: '',
        is_active: manager.is_active,
    });
}

async function saveManager(): Promise<void> {
    if (!nurseryEditMatch || selectedManagerId.value === null) return;
    saving.value = true;
    errorMessage.value = '';

    try {
        const result = await request<{ data: ManagerAccount }>(
            `/api/admin/nurseries/${nurseryEditMatch[1]}/managers/${selectedManagerId.value}`,
            { method: 'PATCH', body: JSON.stringify(managerForm) },
        );
        managerAccounts.value = managerAccounts.value.map((manager) => manager.id === result.data.id ? result.data : manager);
        selectManager(result.data);
        showSuccess('Owner account update ho gaya hai.');
    } catch (error) {
        errorMessage.value = error instanceof Error ? error.message : 'Owner account update nahi hua.';
    } finally {
        saving.value = false;
    }
}

async function saveNursery(): Promise<void> {
    saving.value = true;
    errorMessage.value = '';

    try {
        if (isNurseryEdit && nurseryEditMatch) {
            await request(`/api/admin/nurseries/${nurseryEditMatch[1]}`, {
                method: 'PATCH',
                body: JSON.stringify(nurseryForm),
            });
            redirectWithSuccess('Nursery details update ho gayi hain.', '/app/admin/nurseries');

            return;
        }

        await request('/api/admin/nurseries', { method: 'POST', body: JSON.stringify(nurseryForm) });
        redirectWithSuccess('Nursery aur owner account create ho gaye hain.', '/app/admin/nurseries');
    } catch (error) {
        errorMessage.value = error instanceof Error ? error.message : 'Nursery save nahi hui.';
    } finally {
        saving.value = false;
    }
}

async function loadVarietyNurseries(searchTerm = ''): Promise<void> {
    nurseryOptionsLoading.value = true;
    const nurseryQuery = new URLSearchParams({ per_page: '100' });
    if (searchTerm.trim()) nurseryQuery.set('search', searchTerm.trim());
    let result: Page<Nursery>;

    try {
        result = await request<Page<Nursery>>(`/api/admin/nurseries?${nurseryQuery.toString()}`);
    } catch (error) {
        errorMessage.value = error instanceof Error ? error.message : 'Nursery list load nahi hui.';

        return;
    } finally {
        nurseryOptionsLoading.value = false;
    }

    varietyNurseries.value = result.data;
    const queryNurseryId = Number(new URLSearchParams(window.location.search).get('nursery_id'));
    const selectedNurseryExists = result.data.some((nursery) => nursery.id === selectedNurseryId.value);
    selectedNurseryId.value = selectedNurseryExists
        ? selectedNurseryId.value
        : result.data.some((nursery) => nursery.id === queryNurseryId)
            ? queryNurseryId
            : result.data.find((nursery) => nursery.is_active)?.id ?? result.data[0]?.id ?? null;

    if (selectedNurseryId.value !== null) await loadNurseryVarieties();
    else nurseryVarieties.value = [];
}

function searchNurseryOptions(): void {
    clearTimeout(nurserySearchTimer);
    nurserySearchTimer = setTimeout(() => {
        void loadVarietyNurseries(nurseryOptionSearch.value);
    }, 300);
}

async function loadNurseryVarieties(): Promise<void> {
    if (selectedNurseryId.value === null) {
        nurseryVarieties.value = [];
        varietyTotal.value = 0;

        return;
    }

    const requestId = ++varietyRequestId;
    varietyListLoading.value = true;
    errorMessage.value = '';

    try {
        const query = new URLSearchParams({ page: String(varietyPage.value), per_page: '20' });
        if (varietySearch.value.trim()) query.set('search', varietySearch.value.trim());
        const result = await request<Page<NurseryVariety>>(`/api/admin/nurseries/${selectedNurseryId.value}/varieties?${query.toString()}`);

        if (requestId !== varietyRequestId) return;

        nurseryVarieties.value = result.data;
        varietyPage.value = result.meta.current_page;
        varietyLastPage.value = result.meta.last_page;
        varietyTotal.value = result.meta.total;
    } catch (error) {
        if (requestId === varietyRequestId) {
            errorMessage.value = error instanceof Error ? error.message : 'Variety list load nahi hui.';
        }
    } finally {
        if (requestId === varietyRequestId) varietyListLoading.value = false;
    }
}

async function selectNursery(): Promise<void> {
    varietyPage.value = 1;
    await loadNurseryVarieties();
}

function searchVarieties(): void {
    clearTimeout(varietySearchTimer);
    varietySearchTimer = setTimeout(() => {
        varietyPage.value = 1;
        void loadNurseryVarieties();
    }, 300);
}

async function changeVarietyPage(nextPage: number): Promise<void> {
    if (varietyListLoading.value || nextPage < 1 || nextPage > varietyLastPage.value) return;
    varietyPage.value = nextPage;
    await loadNurseryVarieties();
}

async function setVarietyActive(variety: NurseryVariety): Promise<void> {
    if (selectedNurseryId.value === null) return;
    const isActive = variety.is_active !== true;
    if (!isActive && !window.confirm(`${variety.name} ko is nursery mein disable karein? Iske saare items public list se hide honge.`)) return;

    saving.value = true;
    errorMessage.value = '';

    try {
        await request(`/api/admin/nurseries/${selectedNurseryId.value}/varieties/${variety.id}`, {
            method: 'PATCH',
            body: JSON.stringify({ is_active: isActive }),
        });
        showSuccess(`${variety.name} ${isActive ? 'is nursery mein active' : 'is nursery mein disabled'} hai.`);
        await loadNurseryVarieties();
    } catch (error) {
        errorMessage.value = error instanceof Error ? error.message : 'Variety status update nahi hua.';
    } finally {
        saving.value = false;
    }
}

async function saveVariety(): Promise<void> {
    saving.value = true;
    errorMessage.value = '';

    try {
        const fruitType = varietyForm.fruit_type === '__new__' ? newFruitType.value.trim() : varietyForm.fruit_type;
        await request('/api/varieties', { method: 'POST', body: JSON.stringify({ ...varietyForm, fruit_type: fruitType }) });
        const selectedNursery = selectedNurseryId.value === null ? '' : `?nursery_id=${selectedNurseryId.value}`;
        redirectWithSuccess('Variety master mein add ho gayi hai.', `/app/admin/varieties${selectedNursery}`);
    } catch (error) {
        errorMessage.value = error instanceof Error ? error.message : 'Variety add nahi hui.';
    } finally {
        saving.value = false;
    }
}

async function loadFruitTypes(): Promise<void> {
    const result = await request<{ data: string[] }>('/api/fruit-types');
    fruitTypes.value = result.data;

    if (!fruitTypes.value.includes(varietyForm.fruit_type)) {
        varietyForm.fruit_type = fruitTypes.value[0] ?? '__new__';
    }
}

function consumeSuccessMessage(): void {
    const message = sessionStorage.getItem('superAdminSuccess');
    if (!message) return;
    sessionStorage.removeItem('superAdminSuccess');
    successMessage.value = message;
    window.setTimeout(() => {
        if (successMessage.value === message) successMessage.value = '';
    }, 6000);
}

onMounted(async () => {
    consumeSuccessMessage();

    if (isNurseryEdit) await loadNurseryForm();
    else if (!isNurseryForm && !isVarietiesPage) await loadNurseries();

    if (isVarietiesPage) {
        try {
            await Promise.all([loadVarietyNurseries(), loadFruitTypes()]);
        } catch (error) {
            errorMessage.value = error instanceof Error ? error.message : 'Nursery list load nahi hui.';
        }
    }
});
</script>

<template>
    <div class="flex min-h-screen flex-col bg-stone-50">
        <header class="flex flex-wrap items-center justify-between gap-3 border-b border-stone-200 bg-white px-4 py-3 sm:px-6 lg:px-8">
            <a href="/app/admin/nurseries" class="flex min-h-11 items-center gap-3 text-lg font-bold tracking-tight text-emerald-950">
                <span class="grid size-10 place-items-center rounded-2xl bg-emerald-800 text-xl text-white" aria-hidden="true">✿</span>
                Nursery Saathi <span class="hidden text-sm font-semibold text-stone-500 sm:inline">· Super Admin</span>
            </a>
            <div class="flex items-center gap-3">
                <span class="hidden text-sm text-stone-600 sm:inline">Namaste, {{ props.userName }}</span>
                <button type="button" class="min-h-11 rounded-xl border border-stone-300 px-4 text-sm font-semibold text-stone-700" @click="emit('logout')">Sign out</button>
            </div>
        </header>

        <div class="mx-auto grid w-full max-w-7xl flex-1 content-start gap-4 px-4 py-4 sm:px-6 lg:grid-cols-[14rem_minmax(0,1fr)] lg:gap-7 lg:px-8 lg:py-7">
            <aside class="h-fit rounded-2xl border border-stone-200 bg-white p-2 lg:sticky lg:top-6 lg:p-3">
                <p class="hidden px-3 pb-2 pt-1 text-xs font-bold uppercase tracking-wide text-stone-500 lg:block">Manage</p>
                <nav class="grid grid-cols-2 gap-2 lg:grid-cols-1" aria-label="Super admin menu">
                    <a href="/app/admin/nurseries" :aria-current="activeSection === 'nurseries' ? 'page' : undefined" class="flex min-h-12 items-center gap-3 rounded-xl px-3 text-sm font-bold" :class="activeSection === 'nurseries' ? 'bg-emerald-50 text-emerald-950' : 'text-stone-600 hover:bg-stone-50'">
                        <span aria-hidden="true">🏡</span> Nurseries
                    </a>
                    <a href="/app/admin/varieties" :aria-current="activeSection === 'varieties' ? 'page' : undefined" class="flex min-h-12 items-center gap-3 rounded-xl px-3 text-sm font-bold" :class="activeSection === 'varieties' ? 'bg-emerald-50 text-emerald-950' : 'text-stone-600 hover:bg-stone-50'">
                        <span aria-hidden="true">🌱</span> Varieties
                    </a>
                </nav>
            </aside>

            <main class="min-w-0">
                <div v-if="successMessage" class="mb-5 flex items-start justify-between gap-3 rounded-2xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-semibold text-emerald-950" role="status">
                    <span>{{ successMessage }}</span>
                    <button type="button" class="shrink-0 px-2 text-lg leading-none" aria-label="Dismiss message" @click="successMessage = ''">×</button>
                </div>
                <p v-if="errorMessage" class="mb-5 rounded-2xl border border-red-200 bg-red-50 px-4 py-3 text-sm leading-6 text-red-900" role="alert">{{ errorMessage }}</p>

                <section v-if="!isNurseryForm && !isVarietiesPage" class="grid content-start gap-5">
                    <div class="flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
                        <div>
                            <p class="text-sm font-semibold text-emerald-800">Super Admin</p>
                            <h1 class="mt-1 text-3xl font-bold tracking-tight">Nurseries</h1>
                            <p class="mt-1 text-sm text-stone-600">{{ nurseryTotal }} nursery accounts</p>
                        </div>
                        <a href="/app/admin/nurseries/create" class="inline-flex min-h-12 items-center justify-center rounded-xl bg-emerald-800 px-5 font-bold text-white">+ Add nursery</a>
                    </div>

                    <section class="grid gap-4 rounded-3xl border border-stone-200 bg-white p-4 shadow-sm sm:p-5">
                        <div class="grid gap-3 sm:grid-cols-[minmax(0,1fr)_12rem]">
                            <label class="grid gap-1.5 text-xs font-bold text-stone-600">Search nursery or page name
                                <input v-model="nurserySearch" type="search" placeholder="e.g. Pal Brothers" class="min-h-12 rounded-xl border border-stone-300 px-4 text-base font-normal text-stone-900 outline-none focus:border-emerald-700" @input="searchNurseries">
                            </label>
                            <label class="grid gap-1.5 text-xs font-bold text-stone-600">Show status
                                <select v-model="nurseryStatus" class="min-h-12 rounded-xl border border-stone-300 bg-white px-3 text-base font-normal text-stone-900" @change="nurseryPage = 1; loadNurseries()">
                                    <option value="all">All nurseries</option>
                                    <option value="active">Active</option>
                                    <option value="inactive">Inactive</option>
                                </select>
                            </label>
                        </div>

                        <div v-if="loading" class="py-10 text-center text-stone-600" role="status">Nursery list load ho rahi hai…</div>
                        <div v-else-if="nurseries.length === 0" class="rounded-2xl bg-stone-50 px-5 py-10 text-center">
                            <p class="font-bold">Nursery nahi mili</p>
                            <p class="mt-1 text-sm text-stone-600">Search ya status filter badal kar dekhein.</p>
                        </div>
                        <div v-else class="grid gap-4">
                            <ul v-if="nurseries.length > 0" class="grid gap-3 sm:hidden">
                                <li v-for="nursery in nurseries" :key="nursery.id" class="grid gap-3 rounded-2xl border border-stone-200 p-4">
                                    <div class="flex items-start justify-between gap-3">
                                        <div class="min-w-0">
                                            <p class="font-bold">{{ nursery.name }}</p>
                                            <p class="mt-1 break-all text-xs text-stone-600">/n/{{ nursery.slug }}</p>
                                        </div>
                                        <span class="shrink-0 rounded-full px-2.5 py-1 text-xs font-bold" :class="nursery.is_active ? 'bg-emerald-100 text-emerald-900' : 'bg-stone-200 text-stone-700'">{{ nursery.is_active ? 'Active' : 'Inactive' }}</span>
                                    </div>
                                    <p class="text-sm text-stone-600">{{ nursery.phone || 'No phone' }} · {{ nursery.managers_count }} owner(s)</p>
                                    <div class="grid grid-cols-2 gap-2 border-t border-stone-100 pt-3">
                                        <a :href="`/app/admin/nurseries/${nursery.id}/edit`" class="inline-flex min-h-11 items-center justify-center rounded-xl border border-stone-300 text-sm font-bold">Edit details</a>
                                        <button type="button" :disabled="saving" class="min-h-11 rounded-xl text-sm font-bold disabled:opacity-50" :class="nursery.is_active ? 'text-amber-800' : 'text-emerald-800'" @click="toggleNursery(nursery)">{{ nursery.is_active ? 'Pause nursery' : 'Activate' }}</button>
                                    </div>
                                </li>
                            </ul>
                            <div v-if="nurseries.length > 0" class="hidden overflow-x-auto sm:block">
                                <table class="w-full min-w-[720px] border-collapse text-left text-sm">
                                    <thead><tr class="border-b border-stone-200 text-xs uppercase tracking-wide text-stone-500"><th class="px-3 py-3">Nursery</th><th class="px-3 py-3">Phone</th><th class="px-3 py-3">Owners</th><th class="px-3 py-3">Status</th><th class="px-3 py-3 text-right">Actions</th></tr></thead>
                                    <tbody>
                                        <tr v-for="nursery in nurseries" :key="nursery.id" class="border-b border-stone-100 last:border-0">
                                            <td class="px-3 py-4"><p class="font-bold">{{ nursery.name }}</p><p class="mt-1 text-xs text-stone-500">/n/{{ nursery.slug }}</p></td>
                                            <td class="px-3 py-4">{{ nursery.phone || '—' }}</td>
                                            <td class="px-3 py-4">{{ nursery.managers_count }}</td>
                                            <td class="px-3 py-4"><span class="rounded-full px-2.5 py-1 text-xs font-bold" :class="nursery.is_active ? 'bg-emerald-100 text-emerald-900' : 'bg-stone-200 text-stone-700'">{{ nursery.is_active ? 'Active' : 'Inactive' }}</span></td>
                                            <td class="px-3 py-4"><div class="flex justify-end gap-2"><a :href="`/app/admin/nurseries/${nursery.id}/edit`" class="inline-flex min-h-10 items-center rounded-lg border border-stone-300 px-3 text-xs font-bold">Edit</a><button type="button" :disabled="saving" class="min-h-10 rounded-lg px-3 text-xs font-bold disabled:opacity-50" :class="nursery.is_active ? 'text-amber-800' : 'text-emerald-800'" @click="toggleNursery(nursery)">{{ nursery.is_active ? 'Pause' : 'Activate' }}</button></div></td>
                                        </tr>
                                    </tbody>
                                </table>
                            </div>
                        </div>

                        <nav v-if="!loading && nurseryTotal > 0" class="flex items-center justify-between border-t border-stone-200 pt-3" aria-label="Nursery pages">
                            <p class="text-xs text-stone-600">Page {{ nurseryPage }} of {{ nurseryLastPage }} · {{ nurseryTotal }} total</p>
                            <div class="flex gap-2">
                                <button type="button" :disabled="nurseryPage <= 1 || loading" class="min-h-11 rounded-xl border border-stone-300 px-3 text-sm font-bold disabled:opacity-40" @click="changeNurseryPage(nurseryPage - 1)">Previous</button>
                                <button type="button" :disabled="nurseryPage >= nurseryLastPage || loading" class="min-h-11 rounded-xl border border-stone-300 px-3 text-sm font-bold disabled:opacity-40" @click="changeNurseryPage(nurseryPage + 1)">Next</button>
                            </div>
                        </nav>
                    </section>
                </section>

                <section v-else-if="isNurseryForm" class="mx-auto grid max-w-2xl gap-5">
                    <div>
                        <a href="/app/admin/nurseries" class="text-sm font-bold text-emerald-800">← Back to nurseries</a>
                        <h1 class="mt-3 text-3xl font-bold tracking-tight">{{ isNurseryEdit ? 'Edit nursery' : 'Add a nursery' }}</h1>
                        <p class="mt-1 text-sm leading-6 text-stone-600">{{ isNurseryEdit ? 'Nursery ki public details update karein.' : 'Nursery aur owner account ek saath banayein.' }}</p>
                    </div>
                    <div v-if="loading" class="py-8 text-center text-stone-600" role="status">Nursery details load ho rahi hain…</div>
                    <form v-else class="grid gap-4 rounded-3xl border border-stone-200 bg-white p-5 shadow-sm sm:p-7" @submit.prevent="saveNursery">
                        <label class="grid gap-2 text-sm font-bold">Nursery name
                            <input v-model="nurseryForm.name" required maxlength="255" class="min-h-12 rounded-xl border border-stone-300 px-4 text-base font-normal">
                        </label>
                        <label class="grid gap-2 text-sm font-bold">Public page name
                            <input v-model="nurseryForm.slug" required maxlength="100" pattern="[A-Za-z0-9_-]+" class="min-h-12 rounded-xl border border-stone-300 px-4 text-base font-normal">
                            <span class="text-xs font-normal text-stone-500">Public link: /n/{{ nurseryForm.slug || 'your-nursery' }}</span>
                        </label>
                        <label class="grid gap-2 text-sm font-bold">Phone (optional)
                            <input v-model="nurseryForm.phone" type="tel" maxlength="30" class="min-h-12 rounded-xl border border-stone-300 px-4 text-base font-normal">
                        </label>
                        <label class="grid gap-2 text-sm font-bold">Address (optional)
                            <textarea v-model="nurseryForm.address" rows="3" class="rounded-xl border border-stone-300 px-4 py-3 text-base font-normal"></textarea>
                        </label>
                        <template v-if="isNurseryCreate">
                            <div class="grid gap-1 border-t border-stone-200 pt-4">
                                <h2 class="font-bold">Owner sign in</h2>
                                <p class="text-sm text-stone-600">Owner ko ye email aur password share karein.</p>
                            </div>
                            <label class="grid gap-2 text-sm font-bold">Owner name<input v-model="nurseryForm.manager.name" required maxlength="255" class="min-h-12 rounded-xl border border-stone-300 px-4 text-base font-normal"></label>
                            <label class="grid gap-2 text-sm font-bold">Owner email<input v-model="nurseryForm.manager.email" type="email" required maxlength="255" class="min-h-12 rounded-xl border border-stone-300 px-4 text-base font-normal"></label>
                            <label class="grid gap-2 text-sm font-bold">Temporary password<input v-model="nurseryForm.manager.password" type="password" required minlength="12" autocomplete="new-password" class="min-h-12 rounded-xl border border-stone-300 px-4 text-base font-normal"></label>
                            <label class="grid gap-2 text-sm font-bold">Repeat password<input v-model="nurseryForm.manager.password_confirmation" type="password" required minlength="12" autocomplete="new-password" class="min-h-12 rounded-xl border border-stone-300 px-4 text-base font-normal"></label>
                        </template>
                        <button type="submit" :disabled="saving" class="min-h-14 rounded-xl bg-emerald-800 px-5 text-base font-bold text-white disabled:cursor-wait disabled:opacity-60">{{ saving ? 'Saving…' : isNurseryEdit ? 'Save changes' : 'Create nursery and owner' }}</button>
                    </form>

                    <section v-if="isNurseryEdit && !loading" class="grid gap-4 rounded-3xl border border-stone-200 bg-white p-5 shadow-sm sm:p-7">
                        <div>
                            <h2 class="text-xl font-bold">Owner account</h2>
                            <p class="mt-1 text-sm leading-6 text-stone-600">Owner ka naam, email aur account status yahan edit karein.</p>
                            <p class="mt-2 rounded-xl bg-amber-50 px-3 py-2 text-sm leading-6 text-amber-950">Current password security ke liye hidden rehta hai. Password badalne ke liye naya password enter karein; blank chhodne par wahi rahega.</p>
                        </div>
                        <div v-if="managerAccounts.length === 0" class="rounded-2xl bg-stone-50 px-4 py-6 text-center text-sm text-stone-600">Is nursery ke liye owner account nahi mila.</div>
                        <template v-else>
                            <div class="grid gap-2">
                                <button v-for="manager in managerAccounts" :key="manager.id" type="button" class="flex min-h-14 items-center justify-between gap-3 rounded-xl border px-4 text-left" :class="selectedManagerId === manager.id ? 'border-emerald-700 bg-emerald-50' : 'border-stone-200 bg-white'" @click="selectManager(manager)">
                                    <span class="min-w-0"><span class="block truncate text-sm font-bold">{{ manager.name }}</span><span class="block truncate text-xs text-stone-600">{{ manager.email }}</span></span>
                                    <span class="shrink-0 rounded-full px-2.5 py-1 text-xs font-bold" :class="manager.is_active ? 'bg-emerald-100 text-emerald-900' : 'bg-stone-200 text-stone-700'">{{ manager.is_active ? 'Active' : 'Inactive' }}</span>
                                </button>
                            </div>
                            <form v-if="selectedManagerId !== null" class="grid gap-4 border-t border-stone-200 pt-4" @submit.prevent="saveManager">
                                <label class="grid gap-2 text-sm font-bold">Owner name<input v-model="managerForm.name" required maxlength="255" class="min-h-12 rounded-xl border border-stone-300 px-4 text-base font-normal"></label>
                                <label class="grid gap-2 text-sm font-bold">Owner email<input v-model="managerForm.email" type="email" required maxlength="255" class="min-h-12 rounded-xl border border-stone-300 px-4 text-base font-normal"></label>
                                <label class="grid gap-2 text-sm font-bold">Account status
                                    <select v-model="managerForm.is_active" class="min-h-12 rounded-xl border border-stone-300 bg-white px-4 text-base font-normal"><option :value="true">Active</option><option :value="false">Paused</option></select>
                                </label>
                                <label class="grid gap-2 text-sm font-bold">New password (optional)<input v-model="managerForm.password" type="password" minlength="12" autocomplete="new-password" placeholder="At least 12 characters" class="min-h-12 rounded-xl border border-stone-300 px-4 text-base font-normal"></label>
                                <label class="grid gap-2 text-sm font-bold">Repeat new password<input v-model="managerForm.password_confirmation" type="password" minlength="12" autocomplete="new-password" class="min-h-12 rounded-xl border border-stone-300 px-4 text-base font-normal"></label>
                                <button type="submit" :disabled="saving" class="min-h-14 rounded-xl bg-emerald-800 px-5 font-bold text-white disabled:opacity-60">{{ saving ? 'Saving…' : 'Save owner account' }}</button>
                            </form>
                        </template>
                    </section>
                </section>

                <section v-else-if="isVarietiesPage" class="grid content-start gap-5">
                    <div class="flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
                        <div>
                            <p class="text-sm font-semibold text-emerald-800">Global master · Per nursery control</p>
                            <h1 class="mt-1 text-3xl font-bold tracking-tight">Varieties</h1>
                            <p class="mt-1 max-w-2xl text-sm leading-6 text-stone-600">Har nursery ka active status alag hai. Disable karne par us nursery ke saare variety items public page se hide honge.</p>
                        </div>
                        <a v-if="!isVarietyCreate" href="/app/admin/varieties/create" class="inline-flex min-h-12 items-center justify-center rounded-xl bg-emerald-800 px-5 font-bold text-white">+ Add variety</a>
                    </div>

                    <section v-if="isVarietyCreate" class="mx-auto grid w-full max-w-xl gap-4 rounded-3xl border border-stone-200 bg-white p-5 shadow-sm sm:p-7">
                        <div><a href="/app/admin/varieties" class="text-sm font-bold text-emerald-800">← Back to varieties</a><h2 class="mt-3 text-2xl font-bold">Add global variety</h2><p class="mt-1 text-sm text-stone-600">Sabhi nurseries ke liye fruit type aur variety name add karein.</p></div>
                        <form class="grid gap-4" @submit.prevent="saveVariety">
                            <label class="grid gap-2 text-sm font-bold">Fruit type
                                <select v-model="varietyForm.fruit_type" required class="min-h-12 rounded-xl border border-stone-300 bg-white px-4 text-base font-normal">
                                    <option v-for="fruitType in fruitTypes" :key="fruitType" :value="fruitType" class="capitalize">{{ fruitType }}</option>
                                    <option value="__new__">+ Add new fruit type</option>
                                </select>
                            </label>
                            <label v-if="varietyForm.fruit_type === '__new__'" class="grid gap-2 text-sm font-bold">New fruit type
                                <input v-model="newFruitType" required maxlength="80" pattern="[A-Za-z0-9_-]+" placeholder="e.g. kiwi" class="min-h-12 rounded-xl border border-stone-300 px-4 text-base font-normal">
                                <span class="text-xs font-normal text-stone-500">Letters, numbers, hyphen ya underscore use karein.</span>
                            </label>
                            <label class="grid gap-2 text-sm font-bold">Variety name<input v-model="varietyForm.name" required maxlength="150" placeholder="Super Chief" class="min-h-12 rounded-xl border border-stone-300 px-4 text-base font-normal"></label>
                            <button type="submit" :disabled="saving" class="min-h-14 rounded-xl bg-emerald-800 px-5 font-bold text-white disabled:opacity-60">{{ saving ? 'Saving…' : 'Save variety' }}</button>
                        </form>
                    </section>

                    <section v-else class="grid gap-4 rounded-3xl border border-stone-200 bg-white p-4 shadow-sm sm:p-5">
                        <div class="grid gap-3 sm:grid-cols-2">
                            <label class="grid gap-1.5 text-xs font-bold text-stone-600">Find nursery
                                <input v-model="nurseryOptionSearch" type="search" placeholder="Search nursery" class="min-h-12 rounded-xl border border-stone-300 px-4 text-base font-normal text-stone-900" @input="searchNurseryOptions">
                                <span v-if="nurseryOptionsLoading" class="text-xs font-normal">Searching nurseries…</span>
                            </label>
                            <label class="grid gap-1.5 text-xs font-bold text-stone-600">Select nursery
                                <select v-model.number="selectedNurseryId" class="min-h-12 rounded-xl border border-stone-300 bg-white px-3 text-base font-normal text-stone-900" @change="selectNursery">
                                    <option v-for="nursery in varietyNurseries" :key="nursery.id" :value="nursery.id">{{ nursery.name }}{{ nursery.is_active ? '' : ' (inactive nursery)' }}</option>
                                </select>
                            </label>
                            <label class="grid gap-1.5 text-xs font-bold text-stone-600">Search varieties
                                <input v-model="varietySearch" type="search" placeholder="Apple, Fuyu…" class="min-h-12 rounded-xl border border-stone-300 px-4 text-base font-normal text-stone-900" @input="searchVarieties">
                            </label>
                        </div>
                        <p v-if="varietyNurseries.length === 0 && !varietyListLoading" class="rounded-2xl bg-stone-50 px-4 py-7 text-center text-sm text-stone-600">Pehle nursery add karein. Uske baad yahan variety status manage hoga.</p>
                        <p v-else class="text-sm text-stone-600">Nursery active hone ke saath, public page par variety tabhi dikhegi jab stock item active ho aur stock available ho.</p>
                        <div v-if="varietyListLoading" class="py-8 text-center text-stone-600" role="status">Varieties load ho rahi hain…</div>
                        <p v-else-if="varietyNurseries.length > 0 && nurseryVarieties.length === 0" class="rounded-2xl bg-stone-50 px-5 py-8 text-center text-sm text-stone-600">Is search se variety nahi mili.</p>
                        <div v-else class="grid gap-4">
                        <ul v-if="nurseryVarieties.length > 0" class="grid gap-3 sm:hidden">
                            <li v-for="variety in nurseryVarieties" :key="variety.id" class="grid gap-3 rounded-2xl border border-stone-200 p-4">
                                <div class="flex items-start justify-between gap-3"><div><p class="font-bold">{{ variety.name }}</p><p class="mt-1 text-sm capitalize text-stone-600">{{ variety.fruit_type }} · {{ variety.items_count }} stock item(s)</p></div><span class="shrink-0 rounded-full px-2.5 py-1 text-xs font-bold" :class="variety.is_active === true ? 'bg-emerald-100 text-emerald-900' : variety.is_active === false ? 'bg-stone-200 text-stone-700' : 'bg-amber-100 text-amber-900'">{{ variety.is_active === true ? 'Active' : variety.is_active === false ? 'Inactive' : 'Not set' }}</span></div>
                                <button type="button" :disabled="saving" class="min-h-11 rounded-xl border border-stone-300 px-3 text-sm font-bold disabled:opacity-50" :class="variety.is_active === true ? 'text-amber-800' : 'text-emerald-800'" @click="setVarietyActive(variety)">{{ variety.is_active === true ? 'Disable in this nursery' : 'Enable in this nursery' }}</button>
                            </li>
                        </ul>
                        <div v-if="nurseryVarieties.length > 0" class="hidden overflow-x-auto sm:block">
                            <table class="w-full min-w-[620px] border-collapse text-left text-sm">
                                <thead><tr class="border-b border-stone-200 text-xs uppercase tracking-wide text-stone-500"><th class="px-3 py-3">Variety</th><th class="px-3 py-3">Stock items</th><th class="px-3 py-3">Nursery status</th><th class="px-3 py-3 text-right">Action</th></tr></thead>
                                <tbody>
                                    <tr v-for="variety in nurseryVarieties" :key="variety.id" class="border-b border-stone-100 last:border-0">
                                        <td class="px-3 py-4"><p class="font-bold">{{ variety.name }}</p><p class="mt-1 capitalize text-xs text-stone-500">{{ variety.fruit_type }}</p></td>
                                        <td class="px-3 py-4">{{ variety.items_count }}</td>
                                        <td class="px-3 py-4"><span class="rounded-full px-2.5 py-1 text-xs font-bold" :class="variety.is_active === true ? 'bg-emerald-100 text-emerald-900' : variety.is_active === false ? 'bg-stone-200 text-stone-700' : 'bg-amber-100 text-amber-900'">{{ variety.is_active === true ? 'Active' : variety.is_active === false ? 'Inactive' : 'Not set' }}</span></td>
                                        <td class="px-3 py-4 text-right"><button type="button" :disabled="saving" class="min-h-10 rounded-lg px-3 text-xs font-bold disabled:opacity-50" :class="variety.is_active === true ? 'text-amber-800' : 'text-emerald-800'" @click="setVarietyActive(variety)">{{ variety.is_active === true ? 'Disable for nursery' : 'Enable for nursery' }}</button></td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                        </div>
                        <nav v-if="!varietyListLoading && varietyTotal > 0" class="flex items-center justify-between border-t border-stone-200 pt-3" aria-label="Variety pages">
                            <p class="text-xs text-stone-600">Page {{ varietyPage }} of {{ varietyLastPage }} · {{ varietyTotal }} varieties</p>
                            <div class="flex gap-2"><button type="button" :disabled="varietyPage <= 1" class="min-h-11 rounded-xl border border-stone-300 px-3 text-sm font-bold disabled:opacity-40" @click="changeVarietyPage(varietyPage - 1)">Previous</button><button type="button" :disabled="varietyPage >= varietyLastPage" class="min-h-11 rounded-xl border border-stone-300 px-3 text-sm font-bold disabled:opacity-40" @click="changeVarietyPage(varietyPage + 1)">Next</button></div>
                        </nav>
                    </section>
                </section>
            </main>
        </div>
    </div>
</template>
