<script setup lang="ts">
import { computed, onMounted, reactive, ref } from 'vue';
import CustomerAccountPage from './CustomerAccountPage.vue';
import PublicMarketplacePage from './PublicMarketplacePage.vue';
import PublicNurseryPage from './PublicNurseryPage.vue';
import SuperAdminPage from './SuperAdminPage.vue';
import ManagerWorkspace from './ManagerWorkspace.vue';

const isMarketplaceHome = window.location.pathname === '/';
const isCustomerAccountPage = window.location.pathname === '/account' || window.location.pathname.startsWith('/account/');
const publicNurserySlug = window.location.pathname.match(/^\/n\/([^/]+)\/?$/)?.[1] ?? '';
const isPublicNurseryPage = publicNurserySlug !== '';

interface User {
    id: number;
    name: string;
    email: string | null;
    phone?: string | null;
    role: 'super_admin' | 'manager' | 'customer';
    nursery_id: number | null;
    nursery?: { id: number; name: string; slug: string } | null;
}

interface Variety {
    id: number;
    fruit_type: string;
    name: string;
    is_active: boolean;
}

interface NurseryItem {
    id: number;
    variety: Variety;
    type: 'plant' | 'budwood';
    age_from: number | null;
    age_to: number | null;
    age_label: string | null;
    unit: 'plant' | 'stick';
    price: string;
    pieces_per_bundle: number | null;
    bundle_price: string | null;
    stock: number;
    available_months: number[] | null;
    is_active: boolean;
}

interface Page<T> {
    data: T[];
    links: { next: string | null; prev: string | null };
    meta: { current_page: number; last_page: number; total: number };
}

const user = ref<User | null>(null);
const varieties = ref<Variety[]>([]);
const items = ref<NurseryItem[]>([]);
const inventoryPage = ref(1);
const inventoryLastPage = ref(1);
const inventoryTotal = ref(0);
const loading = ref(true);
const saving = ref(false);
const itemLoading = ref(false);
const showVarietyForm = ref(false);
const editingItemId = ref<number | null>(null);
const formError = ref('');
const logoutError = ref('');
const itemError = ref('');
const varietyError = ref('');
const inventoryFilter = ref<'all' | 'plant' | 'budwood'>('all');
const inventorySearch = ref('');
const loginForm = reactive({ email: '', password: '' });
const itemForm = reactive({
    variety_id: 0,
    type: 'plant' as 'plant' | 'budwood',
    age_from: 1,
    age_to: null as number | null,
    price: 100,
    stock: 0,
    pieces_per_bundle: null as number | null,
    available_months: [] as number[],
});
const itemEditForm = reactive({
    price: 0,
    stock: 0,
    pieces_per_bundle: null as number | null,
    available_months: [] as number[],
    is_active: true,
});
const varietyForm = reactive({ fruit_type: 'apple', name: '' });

const isSuperAdmin = computed(() => user.value?.role === 'super_admin');
const inventoryFirstItem = computed(() => inventoryTotal.value === 0 ? 0 : ((inventoryPage.value - 1) * 10) + 1);
const inventoryLastItem = computed(() => Math.min(inventoryPage.value * 10, inventoryTotal.value));
let managerDataRequest = 0;
let inventorySearchTimer: ReturnType<typeof setTimeout> | undefined;
const monthOptions = [
    { value: 1, label: 'Jan' }, { value: 2, label: 'Feb' }, { value: 3, label: 'Mar' },
    { value: 4, label: 'Apr' }, { value: 5, label: 'May' }, { value: 6, label: 'Jun' },
    { value: 7, label: 'Jul' }, { value: 8, label: 'Aug' }, { value: 9, label: 'Sep' },
    { value: 10, label: 'Oct' }, { value: 11, label: 'Nov' }, { value: 12, label: 'Dec' },
];
const inventoryFilters = ['all', 'plant', 'budwood'] as const;

function formatInr(amount: string): string {
    return new Intl.NumberFormat('en-IN', { maximumFractionDigits: 2 }).format(Number(amount));
}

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

async function loadManagerData(): Promise<void> {
    const requestId = ++managerDataRequest;
    itemLoading.value = true;
    itemError.value = '';

    try {
        const itemQuery = new URLSearchParams({ page: String(inventoryPage.value), per_page: '10' });
        if (inventoryFilter.value !== 'all') itemQuery.set('type', inventoryFilter.value);
        if (inventorySearch.value.trim()) itemQuery.set('search', inventorySearch.value.trim());
        const [itemResult, varietyResult] = await Promise.all([
            request<Page<NurseryItem>>(`/api/items?${itemQuery.toString()}`),
            request<Page<Variety>>('/api/varieties?per_page=100'),
        ]);

        if (requestId !== managerDataRequest) return;

        if (inventoryPage.value > itemResult.meta.last_page) {
            inventoryPage.value = Math.max(1, itemResult.meta.last_page);
            await loadManagerData();
            return;
        }

        items.value = itemResult.data;
        inventoryPage.value = itemResult.meta.current_page;
        inventoryLastPage.value = itemResult.meta.last_page;
        inventoryTotal.value = itemResult.meta.total;
        varieties.value = varietyResult.data;
        if (!itemForm.variety_id && varieties.value.length > 0) itemForm.variety_id = varieties.value[0].id;
    } catch (error) {
        if (requestId === managerDataRequest) {
            itemError.value = error instanceof Error ? error.message : 'Stock list load nahi hui.';
        }
    } finally {
        if (requestId === managerDataRequest) itemLoading.value = false;
    }
}

async function changeInventoryPage(nextPage: number): Promise<void> {
    if (nextPage < 1 || nextPage > inventoryLastPage.value || itemLoading.value) return;

    inventoryPage.value = nextPage;
    await loadManagerData();
}

async function filterInventoryByType(filter: typeof inventoryFilter.value): Promise<void> {
    clearTimeout(inventorySearchTimer);
    inventoryFilter.value = filter;
    inventoryPage.value = 1;
    await loadManagerData();
}

function searchInventory(): void {
    clearTimeout(inventorySearchTimer);
    inventorySearchTimer = setTimeout(() => {
        inventoryPage.value = 1;
        void loadManagerData();
    }, 300);
}

async function loadSession(): Promise<void> {
    loading.value = true;

    try {
        const result = await request<{ data: User }>('/api/me');
        user.value = result.data;
    } catch {
        user.value = null;
    } finally {
        loading.value = false;
    }
}

async function login(): Promise<void> {
    saving.value = true;
    formError.value = '';

    try {
        await fetch('/sanctum/csrf-cookie', { credentials: 'same-origin' });
        const result = await request<{ data: User }>('/api/login', {
            method: 'POST',
            body: JSON.stringify(loginForm),
        });
        user.value = result.data;
        loginForm.password = '';
    } catch (error) {
        formError.value = error instanceof Error ? error.message : 'Login nahi ho paya.';
    } finally {
        saving.value = false;
    }
}

async function saveVariety(): Promise<void> {
    saving.value = true;
    varietyError.value = '';

    try {
        const result = await request<{ data: Variety }>('/api/varieties', {
            method: 'POST',
            body: JSON.stringify(varietyForm),
        });
        varietyForm.name = '';
        showVarietyForm.value = false;
        await loadManagerData();
        itemForm.variety_id = result.data.id;
    } catch (error) {
        varietyError.value = error instanceof Error ? error.message : 'Variety add nahi hui.';
    } finally {
        saving.value = false;
    }
}

function itemPayload(): Record<string, unknown> {
    const payload: Record<string, unknown> = {
        variety_id: itemForm.variety_id,
        type: itemForm.type,
        price: itemForm.price,
        stock: itemForm.stock,
    };

    if (itemForm.type === 'plant') {
        payload.age_from = itemForm.age_from;
        payload.age_to = itemForm.age_to;
    } else {
        payload.pieces_per_bundle = itemForm.pieces_per_bundle;
        payload.available_months = itemForm.available_months;
    }

    return payload;
}

async function createItem(): Promise<void> {
    saving.value = true;
    itemError.value = '';

    try {
        await request('/api/items', { method: 'POST', body: JSON.stringify(itemPayload()) });
        Object.assign(itemForm, {
            variety_id: varieties.value[0]?.id ?? 0,
            type: 'plant',
            age_from: 1,
            age_to: null,
            price: 100,
            stock: 0,
            pieces_per_bundle: null,
            available_months: [],
        });
        await loadManagerData();
    } catch (error) {
        itemError.value = error instanceof Error ? error.message : 'Item save nahi hua.';
    } finally {
        saving.value = false;
    }
}

function beginItemEdit(item: NurseryItem): void {
    editingItemId.value = item.id;
    Object.assign(itemEditForm, {
        price: Number(item.price),
        stock: item.stock,
        pieces_per_bundle: item.pieces_per_bundle,
        available_months: item.available_months ?? [],
        is_active: item.is_active,
    });
    itemError.value = '';
}

async function updateItem(item: NurseryItem): Promise<void> {
    saving.value = true;
    itemError.value = '';

    try {
        await request(`/api/items/${item.id}`, {
            method: 'PATCH',
            body: JSON.stringify(itemEditForm),
        });
        editingItemId.value = null;
        await loadManagerData();
    } catch (error) {
        itemError.value = error instanceof Error ? error.message : 'Item update nahi hua.';
    } finally {
        saving.value = false;
    }
}

async function toggleItem(item: NurseryItem): Promise<void> {
    const nextActive = !item.is_active;
    if (!window.confirm(`${item.variety.name} ${item.type} ko ${nextActive ? 'active' : 'disable'} karein?`)) return;

    try {
        await request(`/api/items/${item.id}`, {
            method: 'PATCH',
            body: JSON.stringify({ is_active: nextActive }),
        });
        await loadManagerData();
    } catch (error) {
        itemError.value = error instanceof Error ? error.message : 'Status update nahi hua.';
    }
}

async function deleteItem(item: NurseryItem): Promise<void> {
    if (!window.confirm(`${item.variety.name} ${item.type} item ko list se delete karein? Aap ise baad mein dobara add kar sakte hain.`)) return;

    try {
        await request(`/api/items/${item.id}`, { method: 'DELETE' });
        await loadManagerData();
    } catch (error) {
        itemError.value = error instanceof Error ? error.message : 'Item delete nahi hua.';
    }
}

async function logout(): Promise<void> {
    logoutError.value = '';

    try {
        await request('/api/logout', { method: 'POST' });
        user.value = null;
        items.value = [];
        varieties.value = [];
        window.location.replace('/login');
    } catch (error) {
        logoutError.value = error instanceof Error ? error.message : 'Sign out nahi ho paya. Dobara try karein.';
    }
}

onMounted(() => {
    if (!isPublicNurseryPage && !isMarketplaceHome && !isCustomerAccountPage) loadSession();
});
</script>

<template>
    <div v-if="logoutError" class="fixed inset-x-4 top-4 z-50 mx-auto max-w-lg rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm font-semibold text-red-900 shadow-lg" role="alert">
        {{ logoutError }}
    </div>
    <PublicMarketplacePage v-if="isMarketplaceHome" />
    <CustomerAccountPage v-else-if="isCustomerAccountPage" />
    <PublicNurseryPage v-else-if="isPublicNurseryPage" :slug="publicNurserySlug" />
    <ManagerWorkspace v-else-if="user?.role === 'manager'" :user="user" @logout="logout" />
    <main v-else class="mx-auto flex min-h-screen w-full max-w-6xl flex-col px-4 pb-10 pt-5 sm:px-6 lg:px-8">
        <header v-if="!isSuperAdmin" class="flex items-center justify-between gap-4 border-b border-stone-200 pb-4">
            <a href="/" class="flex min-h-12 items-center gap-3 text-lg font-bold tracking-tight text-emerald-950">
                <span class="grid size-10 place-items-center rounded-2xl bg-emerald-800 text-xl text-white" aria-hidden="true">✿</span>
                Nursery Saathi
            </a>
            <button
                v-if="user"
                type="button"
                class="min-h-11 rounded-xl border border-stone-300 bg-white px-4 text-sm font-semibold text-stone-700 active:bg-stone-100"
                @click="logout"
            >
                Sign out
            </button>
        </header>

        <div v-if="loading" class="flex flex-1 items-center justify-center py-16 text-stone-600" role="status">
            Loading…
        </div>

        <section v-else-if="!user" class="mx-auto grid w-full max-w-md flex-1 content-center gap-6 py-10">
            <div class="space-y-2 text-center">
                <p class="text-sm font-bold uppercase tracking-widest text-emerald-800">Aapka nursery, aapke haath</p>
                <h1 class="text-3xl font-bold tracking-tight text-stone-950">Welcome back</h1>
                <p class="text-base leading-7 text-stone-600">Apne nursery account mein sign in karein.</p>
            </div>

            <form class="grid gap-4 rounded-3xl border border-stone-200 bg-white p-5 shadow-sm sm:p-7" @submit.prevent="login">
                <label class="grid gap-2 text-sm font-semibold text-stone-800">
                    Email
                    <input v-model="loginForm.email" type="email" autocomplete="username" required class="min-h-13 rounded-xl border border-stone-300 px-4 text-base font-normal outline-none focus:border-emerald-700 focus:ring-2 focus:ring-emerald-700/20">
                </label>
                <label class="grid gap-2 text-sm font-semibold text-stone-800">
                    Password
                    <input v-model="loginForm.password" type="password" autocomplete="current-password" required class="min-h-13 rounded-xl border border-stone-300 px-4 text-base font-normal outline-none focus:border-emerald-700 focus:ring-2 focus:ring-emerald-700/20">
                </label>
                <p v-if="formError" class="rounded-xl bg-red-50 px-4 py-3 text-sm leading-6 text-red-800" role="alert">{{ formError }}</p>
                <button type="submit" :disabled="saving" class="min-h-14 rounded-xl bg-emerald-800 px-5 text-base font-bold text-white active:bg-emerald-900 disabled:cursor-wait disabled:opacity-60">
                    {{ saving ? 'Signing in…' : 'Sign in' }}
                </button>
            </form>
        </section>

        <SuperAdminPage v-else-if="isSuperAdmin" :user-name="user.name" @logout="logout" />

        <section v-else-if="user.role === 'customer'" class="mx-auto grid max-w-md flex-1 content-center gap-4 py-10 text-center">
            <h1 class="text-2xl font-bold text-stone-950">Namaste, {{ user.name }}</h1>
            <p class="text-sm text-stone-600">Aap customer account se signed in hain. Apni profile aur orders dekhne ke liye My Account kholein, ya nursery owner login ke liye sign out karein.</p>
            <div class="flex flex-wrap justify-center gap-3">
                <a href="/account" class="inline-flex min-h-11 items-center rounded-xl bg-emerald-800 px-5 text-sm font-bold text-white">Open My Account</a>
                <a href="/" class="inline-flex min-h-11 items-center rounded-xl border border-stone-300 px-5 text-sm font-bold">Browse Shop</a>
                <button type="button" class="min-h-11 rounded-xl border border-stone-300 px-5 text-sm font-bold" @click="logout">Sign out</button>
            </div>
        </section>

        <section v-else class="grid flex-1 content-start gap-6 py-7">
            <div>
                <p class="text-sm font-semibold text-emerald-800">{{ user.nursery?.name ?? 'Nursery Manager' }}</p>
                <h1 class="mt-1 text-3xl font-bold tracking-tight">Namaste, {{ user.name }}</h1>
                <p class="mt-2 text-stone-600">Plants aur budwood ka stock aur rate yahan manage karein.</p>
                <a v-if="user.nursery?.slug" :href="`/n/${user.nursery.slug}`" target="_blank" rel="noopener" class="mt-3 inline-flex min-h-11 items-center justify-center rounded-xl border border-emerald-800 bg-white px-4 text-sm font-bold text-emerald-900">Open public nursery page</a>
            </div>

            <div class="grid items-start gap-6 xl:grid-cols-[minmax(18rem,0.75fr)_minmax(0,1.25fr)]">
                <div class="grid gap-5">
                    <form class="grid gap-4 rounded-3xl border border-emerald-900/10 bg-emerald-50/70 p-5 sm:p-6" @submit.prevent="createItem">
                        <div>
                            <h2 class="text-xl font-bold">Add stock item</h2>
                            <p class="mt-1 text-sm leading-6 text-stone-600">Har plant age ya budwood ko alag item rakhein.</p>
                        </div>

                        <label class="grid gap-2 text-sm font-semibold">Fruit variety
                            <select v-model.number="itemForm.variety_id" required class="min-h-12 rounded-xl border border-stone-300 bg-white px-4 text-base font-normal outline-none focus:border-emerald-700">
                                <option :value="0" disabled>Select variety</option>
                                <option v-for="variety in varieties" :key="variety.id" :value="variety.id">{{ variety.fruit_type }} · {{ variety.name }}</option>
                            </select>
                        </label>
                        <p v-if="varieties.length === 0" class="text-sm text-stone-600">Variety nahi mili? Neeche “Add missing variety” dabayein.</p>

                        <div class="grid grid-cols-2 gap-2 rounded-xl bg-white p-1">
                            <button type="button" class="min-h-11 rounded-lg text-sm font-bold" :class="itemForm.type === 'plant' ? 'bg-emerald-800 text-white' : 'text-stone-700'" @click="itemForm.type = 'plant'">Plant</button>
                            <button type="button" class="min-h-11 rounded-lg text-sm font-bold" :class="itemForm.type === 'budwood' ? 'bg-emerald-800 text-white' : 'text-stone-700'" @click="itemForm.type = 'budwood'">Budwood stick</button>
                        </div>

                        <div v-if="itemForm.type === 'plant'" class="grid grid-cols-2 gap-3">
                            <label class="grid gap-2 text-sm font-semibold">From age (years)
                                <input v-model.number="itemForm.age_from" type="number" min="1" max="120" required class="min-h-12 w-full rounded-xl border border-stone-300 bg-white px-3 text-base font-normal outline-none focus:border-emerald-700">
                            </label>
                            <label class="grid gap-2 text-sm font-semibold">To age (optional)
                                <input v-model.number="itemForm.age_to" type="number" min="1" max="120" placeholder="Same age" class="min-h-12 w-full rounded-xl border border-stone-300 bg-white px-3 text-base font-normal outline-none focus:border-emerald-700">
                            </label>
                        </div>

                        <template v-else>
                            <label class="grid gap-2 text-sm font-semibold">Sticks in one bundle (optional)
                                <input v-model.number="itemForm.pieces_per_bundle" type="number" min="1" max="10000" class="min-h-12 rounded-xl border border-stone-300 bg-white px-4 text-base font-normal outline-none focus:border-emerald-700">
                            </label>
                            <fieldset class="grid gap-2">
                                <legend class="text-sm font-semibold">Available months (optional)</legend>
                                <div class="grid grid-cols-4 gap-2">
                                    <label v-for="month in monthOptions" :key="month.value" class="flex min-h-10 items-center justify-center gap-1 rounded-lg bg-white px-2 text-xs font-semibold">
                                        <input v-model="itemForm.available_months" type="checkbox" :value="month.value" class="size-4 accent-emerald-800">{{ month.label }}
                                    </label>
                                </div>
                            </fieldset>
                        </template>

                        <div class="grid grid-cols-2 gap-3">
                            <label class="grid gap-2 text-sm font-semibold">Price per {{ itemForm.type === 'plant' ? 'plant' : 'stick' }} (₹)
                                <input v-model.number="itemForm.price" type="number" min="0.01" step="0.01" required class="min-h-12 w-full rounded-xl border border-stone-300 bg-white px-3 text-base font-normal outline-none focus:border-emerald-700">
                            </label>
                            <label class="grid gap-2 text-sm font-semibold">Stock ({{ itemForm.type === 'plant' ? 'plants' : 'sticks' }})
                                <input v-model.number="itemForm.stock" type="number" min="0" step="1" required class="min-h-12 w-full rounded-xl border border-stone-300 bg-white px-3 text-base font-normal outline-none focus:border-emerald-700">
                            </label>
                        </div>
                        <p v-if="itemError" class="rounded-xl bg-red-50 px-4 py-3 text-sm leading-6 text-red-800" role="alert">{{ itemError }}</p>
                        <button type="submit" :disabled="saving || varieties.length === 0" class="min-h-14 rounded-xl bg-emerald-800 px-5 text-base font-bold text-white disabled:cursor-wait disabled:opacity-60">{{ saving ? 'Saving…' : 'Add item' }}</button>
                        <button type="button" class="min-h-11 rounded-xl border border-emerald-800/30 bg-white px-4 text-sm font-bold text-emerald-900" @click="showVarietyForm = !showVarietyForm">{{ showVarietyForm ? 'Close variety form' : 'Add missing variety' }}</button>

                        <div v-if="showVarietyForm" class="grid gap-3 rounded-2xl border border-stone-200 bg-white p-4">
                            <p class="font-bold">New global variety</p>
                            <label class="grid gap-2 text-sm font-semibold">Fruit type
                                <input v-model="varietyForm.fruit_type" list="fruit-type-options" required maxlength="80" class="min-h-11 rounded-xl border border-stone-300 px-3 text-base font-normal">
                            </label>
                            <label class="grid gap-2 text-sm font-semibold">Variety name
                                <input v-model="varietyForm.name" required maxlength="150" class="min-h-11 rounded-xl border border-stone-300 px-3 text-base font-normal">
                            </label>
                            <p v-if="varietyError" class="text-sm text-red-800" role="alert">{{ varietyError }}</p>
                            <button type="button" :disabled="saving" class="min-h-12 rounded-xl bg-stone-800 px-4 font-bold text-white disabled:opacity-60" @click="saveVariety">{{ saving ? 'Saving…' : 'Save variety' }}</button>
                        </div>
                    </form>

                    <datalist id="fruit-type-options">
                        <option value="apple" /><option value="persimmon" /><option value="plum" /><option value="apricot" /><option value="pear" /><option value="cherry" />
                    </datalist>
                </div>

                <section class="grid gap-4 rounded-3xl border border-stone-200 bg-white p-5 shadow-sm sm:p-6">
                    <div class="flex flex-wrap items-end justify-between gap-3">
                        <div>
                            <h2 class="text-xl font-bold">Stock items</h2>
                            <p class="mt-1 text-sm text-stone-600">{{ inventoryTotal }} items · Stock sirf aapko dikhta hai.</p>
                        </div>
                        <input v-model="inventorySearch" type="search" placeholder="Search variety" class="min-h-11 w-full rounded-xl border border-stone-300 px-3 text-sm outline-none focus:border-emerald-700 sm:w-52" @input="searchInventory">
                    </div>
                    <div class="grid grid-cols-3 gap-2 rounded-xl bg-stone-100 p-1">
                        <button v-for="filter in inventoryFilters" :key="filter" type="button" class="min-h-10 rounded-lg text-xs font-bold capitalize sm:text-sm" :class="inventoryFilter === filter ? 'bg-white text-emerald-900 shadow-sm' : 'text-stone-600'" @click="filterInventoryByType(filter)">{{ filter === 'all' ? 'All' : filter === 'budwood' ? 'Budwood' : 'Plants' }}</button>
                    </div>
                    <p v-if="itemError" class="rounded-xl bg-red-50 px-4 py-3 text-sm leading-6 text-red-800" role="alert">{{ itemError }}</p>
                    <div v-if="itemLoading" class="py-8 text-center text-stone-600" role="status">Stock load ho raha hai…</div>
                    <div v-else-if="items.length === 0" class="rounded-2xl bg-stone-50 px-5 py-8 text-center">
                        <p class="font-semibold">Is list mein item nahi hai</p>
                        <p class="mt-1 text-sm text-stone-600">Naya plant ya budwood item add karne ke liye form bharein.</p>
                    </div>
                    <ul v-else class="grid gap-3">
                        <li v-for="item in items" :key="item.id" class="grid gap-3 rounded-2xl border border-stone-200 p-4">
                            <div class="flex flex-wrap items-start justify-between gap-3">
                                <div class="min-w-0">
                                    <p class="truncate font-bold">{{ item.variety.name }} <span class="font-normal text-stone-600">· {{ item.variety.fruit_type }}</span></p>
                                    <p class="mt-1 text-sm text-stone-600">{{ item.type === 'plant' ? `${item.age_label} plant` : 'Budwood stick' }}</p>
                                </div>
                                <span class="rounded-full px-2.5 py-1 text-xs font-bold" :class="item.is_active ? 'bg-emerald-100 text-emerald-900' : 'bg-stone-200 text-stone-700'">{{ item.is_active ? 'Active' : 'Hidden' }}</span>
                            </div>
                            <div class="grid grid-cols-2 gap-2 text-sm sm:grid-cols-3">
                                <div class="rounded-xl bg-stone-50 p-3"><p class="text-xs text-stone-600">Price per {{ item.unit }}</p><p class="mt-1 font-bold">₹{{ formatInr(item.price) }}</p></div>
                                <div class="rounded-xl bg-stone-50 p-3"><p class="text-xs text-stone-600">Available stock</p><p class="mt-1 font-bold">{{ item.stock }} {{ item.unit }}{{ item.stock === 1 ? '' : 's' }}</p></div>
                                <div v-if="item.bundle_price" class="col-span-2 rounded-xl bg-amber-50 p-3 sm:col-span-1"><p class="text-xs text-stone-600">{{ item.pieces_per_bundle }} sticks ka bundle</p><p class="mt-1 font-bold">₹{{ formatInr(item.bundle_price) }}</p></div>
                            </div>
                            <p v-if="item.available_months?.length" class="text-xs text-stone-600">Available months: {{ item.available_months.map((month) => monthOptions.find((option) => option.value === month)?.label).join(', ') }}</p>
                            <form v-if="editingItemId === item.id" class="grid gap-3 rounded-xl bg-stone-50 p-3 sm:grid-cols-2" @submit.prevent="updateItem(item)">
                                <label class="grid gap-2 text-sm font-semibold">Price per {{ item.unit }} (₹)
                                    <input v-model.number="itemEditForm.price" type="number" min="0.01" step="0.01" required class="min-h-11 rounded-lg border border-stone-300 bg-white px-3 font-normal">
                                </label>
                                <label class="grid gap-2 text-sm font-semibold">Stock
                                    <input v-model.number="itemEditForm.stock" type="number" min="0" required class="min-h-11 rounded-lg border border-stone-300 bg-white px-3 font-normal">
                                </label>
                                <template v-if="item.type === 'budwood'">
                                    <label class="grid gap-2 text-sm font-semibold">Sticks per bundle
                                        <input v-model.number="itemEditForm.pieces_per_bundle" type="number" min="1" class="min-h-11 rounded-lg border border-stone-300 bg-white px-3 font-normal">
                                    </label>
                                    <fieldset class="grid gap-2 sm:col-span-2">
                                        <legend class="text-sm font-semibold">Available months</legend>
                                        <div class="grid grid-cols-4 gap-2 sm:grid-cols-6">
                                            <label v-for="month in monthOptions" :key="month.value" class="flex min-h-9 items-center justify-center gap-1 rounded-lg bg-white text-xs font-semibold"><input v-model="itemEditForm.available_months" type="checkbox" :value="month.value" class="size-4 accent-emerald-800">{{ month.label }}</label>
                                        </div>
                                    </fieldset>
                                </template>
                                <div class="flex gap-2 sm:col-span-2">
                                    <button type="submit" :disabled="saving" class="min-h-11 flex-1 rounded-xl bg-emerald-800 px-3 font-bold text-white disabled:opacity-60">{{ saving ? 'Saving…' : 'Save changes' }}</button>
                                    <button type="button" class="min-h-11 rounded-xl border border-stone-300 px-3 font-semibold" @click="editingItemId = null">Cancel</button>
                                </div>
                            </form>
                            <div v-else class="flex flex-wrap gap-2 border-t border-stone-100 pt-3">
                                <button type="button" class="min-h-11 flex-1 rounded-xl border border-stone-300 px-3 text-sm font-bold active:bg-stone-100" @click="beginItemEdit(item)">Edit price / stock</button>
                                <button type="button" class="min-h-11 rounded-xl px-3 text-sm font-bold" :class="item.is_active ? 'text-amber-800' : 'text-emerald-800'" @click="toggleItem(item)">{{ item.is_active ? 'Hide' : 'Show' }}</button>
                                <button type="button" class="min-h-11 rounded-xl px-3 text-sm font-bold text-red-800" @click="deleteItem(item)">Delete</button>
                            </div>
                        </li>
                    </ul>
                    <nav v-if="inventoryLastPage > 1" class="flex flex-col gap-3 border-t border-stone-200 pt-4 sm:flex-row sm:items-center sm:justify-between" aria-label="Stock item pages">
                        <p class="text-center text-sm text-stone-600 sm:text-left">{{ inventoryFirstItem }}–{{ inventoryLastItem }} of {{ inventoryTotal }}</p>
                        <div class="grid grid-cols-2 gap-2">
                            <button type="button" :disabled="inventoryPage === 1 || itemLoading" class="min-h-11 rounded-xl border border-stone-300 px-4 text-sm font-bold disabled:opacity-50" @click="changeInventoryPage(inventoryPage - 1)">Previous</button>
                            <button type="button" :disabled="inventoryPage === inventoryLastPage || itemLoading" class="min-h-11 rounded-xl border border-stone-300 px-4 text-sm font-bold disabled:opacity-50" @click="changeInventoryPage(inventoryPage + 1)">Next</button>
                        </div>
                    </nav>
                </section>
            </div>
        </section>
    </main>
</template>
