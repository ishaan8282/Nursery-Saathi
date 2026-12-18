<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, reactive, ref } from 'vue';

interface CustomerUser {
    id: number;
    name: string;
    phone: string | null;
    email: string | null;
    village_city: string | null;
    default_address: string | null;
    role: 'super_admin' | 'manager' | 'customer';
    created_at?: string;
}

interface CustomerStats {
    orders_count: number;
    active_orders_count: number;
    delivered_orders_count: number;
    total_spent: string;
    nurseries_count: number;
}

interface OrderLine {
    id: number;
    item_description: string;
    quantity: number;
    rate: string;
    line_total: string;
}

interface CustomerOrder {
    id: number;
    order_number: string | null;
    booking_date: string;
    expected_delivery_date: string | null;
    delivered_at: string | null;
    requirement_notes: string | null;
    status: 'new' | 'confirmed' | 'delivered' | 'cancelled';
    source: string;
    fulfillment_type: 'pickup' | 'delivery' | null;
    delivery_fee: string;
    shipping_address: string | null;
    payment_method: string | null;
    payment_status: string;
    total: string;
    paid: string;
    due: string;
    nursery?: { id: number; name: string; slug: string; phone: string | null; address: string | null };
    lines?: OrderLine[];
}

interface Page<T> {
    data: T[];
    meta: { current_page: number; last_page: number; total: number };
}

const currentPath = ref(window.location.pathname);
const section = computed<'overview' | 'orders' | 'profile' | 'security'>(() => {
    const match = currentPath.value.match(/^\/account(?:\/([^/]+))?/);
    const seg = match?.[1] ?? 'overview';
    if (seg === 'orders' || seg === 'profile' || seg === 'security') return seg;
    return 'overview';
});

const menuItems = [
    { key: 'overview', label: 'Overview', icon: '🏠', href: '/account' },
    { key: 'orders', label: 'My Orders', icon: '📦', href: '/account/orders' },
    { key: 'profile', label: 'My Profile', icon: '👤', href: '/account/profile' },
    { key: 'security', label: 'Password', icon: '🔒', href: '/account/security' },
];

const loading = ref(true);
const saving = ref(false);
const errorMessage = ref('');
const successMessage = ref('');

const user = ref<CustomerUser | null>(null);
const stats = ref<CustomerStats | null>(null);
const recentOrders = ref<CustomerOrder[]>([]);

// Auth forms (when visiting /account logged out)
const authMode = ref<'login' | 'register'>('login');
const loginForm = reactive({ login: '', password: '' });
const registerForm = reactive({ name: '', phone: '', email: '', password: '', password_confirmation: '' });

// Orders state
const orders = ref<CustomerOrder[]>([]);
const ordersPage = ref(1);
const ordersLastPage = ref(1);
const ordersTotal = ref(0);
const ordersStatus = ref<'all' | 'confirmed' | 'delivered' | 'cancelled'>('all');
const ordersSearch = ref('');

// Profile edit form
const profileForm = reactive({
    name: '',
    phone: '',
    email: '',
    village_city: '',
    default_address: '',
});

// Password form
const passwordForm = reactive({
    current_password: '',
    password: '',
    password_confirmation: '',
});

let searchTimer: ReturnType<typeof setTimeout> | undefined;

function csrfToken(): string {
    const entry = document.cookie.split('; ').find((cookie) => cookie.startsWith('XSRF-TOKEN='));
    return entry ? decodeURIComponent(entry.slice('XSRF-TOKEN='.length)) : '';
}

function formatInr(amount: string | number): string {
    return new Intl.NumberFormat('en-IN', { maximumFractionDigits: 2 }).format(Number(amount));
}

async function request<T>(url: string, options: RequestInit = {}): Promise<T> {
    const headers = new Headers(options.headers);
    headers.set('Accept', 'application/json');
    const method = (options.method ?? 'GET').toUpperCase();

    if (['POST', 'PUT', 'PATCH', 'DELETE'].includes(method)) {
        const token = csrfToken();
        if (token) headers.set('X-XSRF-TOKEN', token);
        if (options.body) headers.set('Content-Type', 'application/json');
    }

    const response = await fetch(url, { ...options, headers, credentials: 'same-origin' });
    const payload = response.status === 204 ? null : await response.json().catch(() => null);

    if (!response.ok) {
        const validationMessage = payload?.errors ? Object.values(payload.errors as Record<string, string[]>).flat()[0] : null;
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

function navigateTo(path: string): void {
    if (path === currentPath.value) return;
    window.history.pushState({}, '', path);
    currentPath.value = path;
    errorMessage.value = '';
    window.scrollTo(0, 0);
    void loadSectionData();
}

function navigateFromMenu(event: MouseEvent, path: string): void {
    if (event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
    event.preventDefault();
    navigateTo(path);
}

function syncProfileForm(account: CustomerUser): void {
    profileForm.name = account.name;
    profileForm.phone = account.phone ?? '';
    profileForm.email = account.email ?? '';
    profileForm.village_city = account.village_city ?? '';
    profileForm.default_address = account.default_address ?? '';
}

async function loadAccount(): Promise<void> {
    loading.value = true;
    errorMessage.value = '';
    try {
        const response = await request<{ data: { user: CustomerUser; stats: CustomerStats } }>('/api/customer/profile');
        user.value = response.data.user;
        stats.value = response.data.stats;
        syncProfileForm(response.data.user);
        await loadSectionData();
    } catch {
        user.value = null;
        stats.value = null;
    } finally {
        loading.value = false;
    }
}

async function loadOrders(page = 1): Promise<void> {
    try {
        const query = new URLSearchParams({ page: String(page) });
        if (ordersStatus.value !== 'all') query.set('status', ordersStatus.value);
        if (ordersSearch.value.trim()) query.set('search', ordersSearch.value.trim());

        const result = await request<Page<CustomerOrder>>(`/api/customer/orders?${query.toString()}`);
        orders.value = result.data;
        ordersPage.value = result.meta.current_page;
        ordersLastPage.value = result.meta.last_page;
        ordersTotal.value = result.meta.total;
        if (page === 1 && ordersStatus.value === 'all' && !ordersSearch.value.trim()) {
            recentOrders.value = result.data.slice(0, 4);
        }
    } catch (error) {
        errorMessage.value = error instanceof Error ? error.message : 'Orders load nahi hue.';
    }
}

async function loadSectionData(): Promise<void> {
    if (!user.value) return;
    if (section.value === 'overview' || section.value === 'orders') {
        await loadOrders(1);
    }
}

function searchOrders(): void {
    clearTimeout(searchTimer);
    searchTimer = setTimeout(() => {
        void loadOrders(1);
    }, 300);
}

async function saveProfile(): Promise<void> {
    saving.value = true;
    errorMessage.value = '';
    try {
        const response = await request<{ data: CustomerUser }>('/api/customer/profile', {
            method: 'PATCH',
            body: JSON.stringify({
                name: profileForm.name,
                phone: profileForm.phone,
                email: profileForm.email || null,
                village_city: profileForm.village_city || null,
                default_address: profileForm.default_address || null,
            }),
        });
        user.value = response.data;
        syncProfileForm(response.data);
        showSuccess('Aapki profile details save ho gayi hain.');
    } catch (error) {
        errorMessage.value = error instanceof Error ? error.message : 'Profile update nahi hui.';
    } finally {
        saving.value = false;
    }
}

async function savePassword(): Promise<void> {
    saving.value = true;
    errorMessage.value = '';
    try {
        await request('/api/customer/password', {
            method: 'PATCH',
            body: JSON.stringify(passwordForm),
        });
        passwordForm.current_password = '';
        passwordForm.password = '';
        passwordForm.password_confirmation = '';
        showSuccess('Password update ho gaya.');
    } catch (error) {
        errorMessage.value = error instanceof Error ? error.message : 'Password update nahi hua.';
    } finally {
        saving.value = false;
    }
}

async function cancelOrder(order: CustomerOrder): Promise<void> {
    if (!window.confirm(`Order ${order.order_number ?? `#${order.id}`} cancel karein?`)) return;
    saving.value = true;
    errorMessage.value = '';
    try {
        await request(`/api/customer/orders/${order.id}/cancel`, { method: 'POST' });
        showSuccess(`Order ${order.order_number ?? `#${order.id}`} cancel ho gaya.`);
        await loadAccount();
    } catch (error) {
        errorMessage.value = error instanceof Error ? error.message : 'Order cancel nahi hua.';
    } finally {
        saving.value = false;
    }
}

async function loginCustomer(): Promise<void> {
    saving.value = true;
    errorMessage.value = '';
    try {
        await fetch('/sanctum/csrf-cookie', { credentials: 'same-origin' });
        await request('/api/customer/login', { method: 'POST', body: JSON.stringify(loginForm) });
        loginForm.password = '';
        await loadAccount();
    } catch (error) {
        errorMessage.value = error instanceof Error ? error.message : 'Sign in nahi ho paya.';
    } finally {
        saving.value = false;
    }
}

async function registerCustomer(): Promise<void> {
    saving.value = true;
    errorMessage.value = '';
    try {
        await fetch('/sanctum/csrf-cookie', { credentials: 'same-origin' });
        await request('/api/customer/register', { method: 'POST', body: JSON.stringify(registerForm) });
        registerForm.password = '';
        registerForm.password_confirmation = '';
        await loadAccount();
    } catch (error) {
        errorMessage.value = error instanceof Error ? error.message : 'Account nahi ban paya.';
    } finally {
        saving.value = false;
    }
}

async function logout(): Promise<void> {
    saving.value = true;
    try {
        await request('/api/logout', { method: 'POST' });
        window.location.assign('/');
    } finally {
        saving.value = false;
    }
}

function handlePopState(): void {
    currentPath.value = window.location.pathname;
    void loadSectionData();
}

onMounted(() => {
    window.addEventListener('popstate', handlePopState);
    void loadAccount();
});

onBeforeUnmount(() => {
    window.removeEventListener('popstate', handlePopState);
    if (searchTimer) clearTimeout(searchTimer);
});
</script>

<template>
    <div class="flex min-h-screen flex-col bg-stone-50">
        <header class="flex flex-wrap items-center justify-between gap-3 border-b border-stone-200 bg-white px-4 py-3 sm:px-6 lg:px-8">
            <a href="/" class="flex min-h-11 items-center gap-3 text-lg font-bold tracking-tight text-emerald-950">
                <span class="grid size-10 place-items-center rounded-2xl bg-emerald-800 text-xl text-white" aria-hidden="true">✿</span>
                Nursery Saathi <span class="hidden text-sm font-semibold text-stone-500 sm:inline">· My Account</span>
            </a>
            <div class="flex items-center gap-2">
                <a href="/" class="inline-flex min-h-11 items-center rounded-xl border border-stone-300 px-3.5 text-sm font-bold text-stone-800">← Back to Shop</a>
                <button v-if="user" type="button" :disabled="saving" class="min-h-11 rounded-xl border border-stone-300 px-3.5 text-sm font-bold text-stone-700" @click="logout">Sign out</button>
            </div>
        </header>

        <div v-if="loading" class="flex flex-1 items-center justify-center py-16 text-stone-600">Account load ho raha hai…</div>

        <!-- Logged out view -->
        <main v-else-if="!user" class="mx-auto grid w-full max-w-md flex-1 content-center gap-5 px-4 py-10">
            <div class="text-center">
                <p class="text-xs font-bold uppercase tracking-widest text-emerald-800">Customer Account</p>
                <h1 class="mt-1 text-3xl font-extrabold text-stone-950">Apna account kholein</h1>
                <p class="mt-1 text-sm text-stone-600">Profile, saved address aur apne sabhi orders dekhne ke liye sign in karein.</p>
            </div>

            <div class="grid gap-4 rounded-3xl border border-stone-200 bg-white p-5 shadow-sm sm:p-6">
                <div class="grid grid-cols-2 gap-1 rounded-xl bg-stone-100 p-1">
                    <button type="button" class="min-h-10 rounded-lg text-sm font-bold" :class="authMode === 'login' ? 'bg-white text-emerald-950 shadow-sm' : 'text-stone-600'" @click="authMode = 'login'; errorMessage = ''">Sign In</button>
                    <button type="button" class="min-h-10 rounded-lg text-sm font-bold" :class="authMode === 'register' ? 'bg-white text-emerald-950 shadow-sm' : 'text-stone-600'" @click="authMode = 'register'; errorMessage = ''">Create Account</button>
                </div>

                <p v-if="errorMessage" class="rounded-xl bg-red-50 px-3.5 py-2.5 text-sm font-semibold text-red-900" role="alert">{{ errorMessage }}</p>

                <form v-if="authMode === 'login'" class="grid gap-3" @submit.prevent="loginCustomer">
                    <label class="grid gap-1 text-xs font-bold">Phone number ya Email *<input v-model="loginForm.login" required class="min-h-11 rounded-xl border border-stone-300 px-3 text-base font-normal"></label>
                    <label class="grid gap-1 text-xs font-bold">Password *<input v-model="loginForm.password" type="password" required class="min-h-11 rounded-xl border border-stone-300 px-3 text-base font-normal"></label>
                    <button type="submit" :disabled="saving" class="min-h-12 rounded-xl bg-emerald-800 font-bold text-white">{{ saving ? 'Signing in…' : 'Sign in' }}</button>
                </form>

                <form v-else class="grid gap-3" @submit.prevent="registerCustomer">
                    <label class="grid gap-1 text-xs font-bold">Poora naam *<input v-model="registerForm.name" required class="min-h-11 rounded-xl border border-stone-300 px-3 text-base font-normal"></label>
                    <label class="grid gap-1 text-xs font-bold">Phone number *<input v-model="registerForm.phone" type="tel" required class="min-h-11 rounded-xl border border-stone-300 px-3 text-base font-normal"></label>
                    <label class="grid gap-1 text-xs font-bold">Email (optional)<input v-model="registerForm.email" type="email" class="min-h-11 rounded-xl border border-stone-300 px-3 text-base font-normal"></label>
                    <label class="grid gap-1 text-xs font-bold">Password (min 6) *<input v-model="registerForm.password" type="password" required minlength="6" class="min-h-11 rounded-xl border border-stone-300 px-3 text-base font-normal"></label>
                    <label class="grid gap-1 text-xs font-bold">Confirm password *<input v-model="registerForm.password_confirmation" type="password" required minlength="6" class="min-h-11 rounded-xl border border-stone-300 px-3 text-base font-normal"></label>
                    <button type="submit" :disabled="saving" class="min-h-12 rounded-xl bg-emerald-800 font-bold text-white">{{ saving ? 'Creating…' : 'Create account' }}</button>
                </form>
            </div>
        </main>

        <!-- Signed in Customer Workspace -->
        <div v-else class="mx-auto grid w-full max-w-6xl flex-1 content-start gap-4 px-4 py-5 sm:px-6 lg:grid-cols-[14rem_minmax(0,1fr)] lg:gap-7 lg:px-8 lg:py-7">
            <aside class="h-fit rounded-2xl border border-stone-200 bg-white p-2 lg:sticky lg:top-6 lg:p-3">
                <div class="hidden border-b border-stone-100 px-3 pb-3 pt-1 lg:block">
                    <p class="truncate font-bold text-stone-950">{{ user.name }}</p>
                    <p class="truncate text-xs text-stone-600">{{ user.phone ?? user.email }}</p>
                </div>
                <nav class="grid grid-cols-2 gap-1.5 pt-1 sm:grid-cols-4 lg:grid-cols-1" aria-label="Customer account menu">
                    <a
                        v-for="item in menuItems"
                        :key="item.key"
                        :href="item.href"
                        class="flex min-h-11 items-center gap-2.5 rounded-xl px-3 text-sm font-bold"
                        :class="section === item.key ? 'bg-emerald-50 text-emerald-950' : 'text-stone-600 hover:bg-stone-50'"
                        @click="navigateFromMenu($event, item.href)"
                    ><span aria-hidden="true">{{ item.icon }}</span>{{ item.label }}</a>
                </nav>
            </aside>

            <main class="min-w-0">
                <div v-if="successMessage" class="mb-5 flex items-start justify-between gap-3 rounded-2xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-semibold text-emerald-950" role="status">
                    <span>{{ successMessage }}</span>
                    <button type="button" class="px-2 text-lg leading-none" @click="successMessage = ''">×</button>
                </div>
                <p v-if="errorMessage" class="mb-5 rounded-2xl border border-red-200 bg-red-50 px-4 py-3 text-sm font-semibold text-red-900" role="alert">{{ errorMessage }}</p>

                <!-- OVERVIEW -->
                <section v-if="section === 'overview'" class="grid gap-5">
                    <div>
                        <p class="text-sm font-semibold text-emerald-800">Customer Account</p>
                        <h1 class="mt-1 text-3xl font-bold tracking-tight">Namaste, {{ user.name }}</h1>
                        <p class="mt-1 text-sm text-stone-600">Apni profile, saved delivery address aur orders yahan manage karein.</p>
                    </div>

                    <div v-if="stats" class="grid grid-cols-2 gap-3 sm:grid-cols-4">
                        <article class="rounded-2xl border bg-white p-4 shadow-sm"><p class="text-xs text-stone-500">Total Orders</p><p class="mt-1 text-2xl font-extrabold">{{ stats.orders_count }}</p></article>
                        <article class="rounded-2xl border bg-white p-4 shadow-sm"><p class="text-xs text-stone-500">Active Orders</p><p class="mt-1 text-2xl font-extrabold text-emerald-900">{{ stats.active_orders_count }}</p></article>
                        <article class="rounded-2xl border bg-white p-4 shadow-sm"><p class="text-xs text-stone-500">Delivered</p><p class="mt-1 text-2xl font-extrabold">{{ stats.delivered_orders_count }}</p></article>
                        <article class="rounded-2xl border bg-white p-4 shadow-sm"><p class="text-xs text-stone-500">Total Spent</p><p class="mt-1 text-xl font-extrabold">₹{{ formatInr(stats.total_spent) }}</p></article>
                    </div>

                    <div class="grid gap-4 lg:grid-cols-2">
                        <section class="grid gap-3 rounded-3xl border border-stone-200 bg-white p-5 shadow-sm">
                            <div class="flex items-center justify-between">
                                <h2 class="font-bold text-stone-950">Profile & Saved Address</h2>
                                <a href="/account/profile" class="text-xs font-bold text-emerald-800" @click="navigateFromMenu($event, '/account/profile')">Edit profile →</a>
                            </div>
                            <dl class="grid gap-2 text-sm">
                                <div><dt class="text-xs text-stone-500">Name</dt><dd class="font-semibold">{{ user.name }}</dd></div>
                                <div><dt class="text-xs text-stone-500">Phone</dt><dd class="font-semibold">{{ user.phone ?? '—' }}</dd></div>
                                <div><dt class="text-xs text-stone-500">Email</dt><dd class="font-semibold">{{ user.email ?? 'Not added' }}</dd></div>
                                <div><dt class="text-xs text-stone-500">Default Delivery Address</dt><dd class="text-stone-700">{{ user.default_address || 'Abhi address save nahi hai — checkout par auto-fill ke liye add karein.' }}</dd></div>
                            </dl>
                        </section>

                        <section class="grid gap-3 rounded-3xl border border-stone-200 bg-white p-5 shadow-sm">
                            <div class="flex items-center justify-between">
                                <h2 class="font-bold text-stone-950">Recent Orders</h2>
                                <a href="/account/orders" class="text-xs font-bold text-emerald-800" @click="navigateFromMenu($event, '/account/orders')">View all →</a>
                            </div>
                            <p v-if="recentOrders.length === 0" class="py-6 text-center text-sm text-stone-600">Abhi aapne koi order nahi kiya hai.</p>
                            <ul v-else class="grid gap-2.5">
                                <li v-for="order in recentOrders" :key="order.id" class="flex items-center justify-between gap-2 rounded-2xl border border-stone-100 p-3 text-sm">
                                    <div class="min-w-0">
                                        <p class="truncate font-bold">{{ order.order_number ?? `#${order.id}` }}</p>
                                        <p class="truncate text-xs text-stone-600">{{ order.nursery?.name }} · {{ order.booking_date }}</p>
                                    </div>
                                    <div class="text-right">
                                        <p class="font-bold">₹{{ formatInr(order.total) }}</p>
                                        <span class="rounded-full bg-emerald-100 px-2 py-0.5 text-[11px] font-bold capitalize text-emerald-900">{{ order.status }}</span>
                                    </div>
                                </li>
                            </ul>
                        </section>
                    </div>
                </section>

                <!-- MY ORDERS -->
                <section v-else-if="section === 'orders'" class="grid gap-5">
                    <div>
                        <h1 class="text-3xl font-bold tracking-tight">My Orders</h1>
                        <p class="mt-1 text-sm text-stone-600">{{ ordersTotal }} total order(s)</p>
                    </div>

                    <section class="grid gap-4 rounded-3xl border border-stone-200 bg-white p-4 shadow-sm sm:p-5">
                        <div class="grid gap-3 sm:grid-cols-[minmax(0,1fr)_11rem]">
                            <input v-model="ordersSearch" type="search" placeholder="Search ORD-... ya nursery name" class="min-h-11 rounded-xl border border-stone-300 px-4 text-sm" @input="searchOrders">
                            <select v-model="ordersStatus" class="min-h-11 rounded-xl border border-stone-300 bg-white px-3 text-sm" @change="loadOrders(1)">
                                <option value="all">All status</option>
                                <option value="confirmed">Confirmed</option>
                                <option value="delivered">Delivered</option>
                                <option value="cancelled">Cancelled</option>
                            </select>
                        </div>

                        <p v-if="orders.length === 0" class="py-10 text-center text-sm text-stone-600">Koi order nahi mila.</p>
                        <ul v-else class="grid gap-3">
                            <li v-for="order in orders" :key="order.id" class="grid gap-3 rounded-2xl border border-stone-200 p-4">
                                <div class="flex flex-wrap items-start justify-between gap-2">
                                    <div>
                                        <p class="font-bold text-stone-950">{{ order.order_number ?? `#${order.id}` }}</p>
                                        <p class="text-xs text-stone-600">
                                            <a v-if="order.nursery?.slug" :href="`/n/${order.nursery.slug}`" class="font-bold text-emerald-900 hover:underline">{{ order.nursery.name }}</a>
                                            · {{ order.booking_date }}
                                            <span v-if="order.fulfillment_type"> · {{ order.fulfillment_type === 'delivery' ? 'Home Delivery' : 'Self-Pickup' }}</span>
                                        </p>
                                    </div>
                                    <span class="rounded-full px-2.5 py-1 text-xs font-bold capitalize" :class="order.status === 'cancelled' ? 'bg-red-100 text-red-900' : 'bg-emerald-100 text-emerald-900'">{{ order.status }}</span>
                                </div>

                                <ul v-if="order.lines?.length" class="grid gap-1 rounded-xl bg-stone-50 p-3 text-sm text-stone-700">
                                    <li v-for="line in order.lines" :key="line.id" class="flex justify-between gap-2">
                                        <span>{{ line.item_description }} × {{ line.quantity }}</span>
                                        <b>₹{{ formatInr(line.line_total) }}</b>
                                    </li>
                                </ul>

                                <p v-if="order.shipping_address" class="text-xs text-stone-600"><b>Delivery address:</b> {{ order.shipping_address }}</p>
                                <p v-else-if="order.fulfillment_type === 'pickup' && order.nursery?.address" class="text-xs text-stone-600"><b>Pickup nursery address:</b> {{ order.nursery.address }}</p>

                                <div class="flex flex-wrap items-center justify-between gap-3 border-t border-stone-100 pt-3 text-sm">
                                    <div class="flex flex-wrap gap-3 text-xs text-stone-600">
                                        <span>Total: <b class="text-stone-950">₹{{ formatInr(order.total) }}</b></span>
                                        <span>Paid: <b class="text-emerald-900">₹{{ formatInr(order.paid) }}</b></span>
                                        <span>Due: <b>₹{{ formatInr(order.due) }}</b></span>
                                    </div>
                                    <div class="flex gap-2">
                                        <a v-if="order.nursery?.phone" :href="`tel:${order.nursery.phone}`" class="inline-flex min-h-9 items-center rounded-lg border border-stone-300 px-3 text-xs font-bold">Call nursery</a>
                                        <button
                                            v-if="(order.status === 'new' || order.status === 'confirmed') && Number(order.paid) === 0"
                                            type="button"
                                            :disabled="saving"
                                            class="min-h-9 rounded-lg border border-red-200 px-3 text-xs font-bold text-red-800 hover:bg-red-50"
                                            @click="cancelOrder(order)"
                                        >Cancel order</button>
                                    </div>
                                </div>
                            </li>
                        </ul>

                        <nav v-if="ordersLastPage > 1" class="flex items-center justify-between border-t pt-3 text-xs">
                            <span>Page {{ ordersPage }} of {{ ordersLastPage }}</span>
                            <div class="flex gap-2">
                                <button type="button" :disabled="ordersPage <= 1" class="rounded-lg border px-3 py-1.5 font-bold" @click="loadOrders(ordersPage - 1)">Previous</button>
                                <button type="button" :disabled="ordersPage >= ordersLastPage" class="rounded-lg border px-3 py-1.5 font-bold" @click="loadOrders(ordersPage + 1)">Next</button>
                            </div>
                        </nav>
                    </section>
                </section>

                <!-- MY PROFILE -->
                <section v-else-if="section === 'profile'" class="grid max-w-2xl gap-5">
                    <div>
                        <h1 class="text-3xl font-bold tracking-tight">My Profile</h1>
                        <p class="mt-1 text-sm text-stone-600">Apni contact details aur default delivery address update karein.</p>
                    </div>
                    <form class="grid gap-4 rounded-3xl border border-stone-200 bg-white p-5 shadow-sm sm:p-6" @submit.prevent="saveProfile">
                        <label class="grid gap-1 text-xs font-bold">Poora naam *<input v-model="profileForm.name" required maxlength="255" class="min-h-11 rounded-xl border border-stone-300 px-3 text-base font-normal"></label>
                        <div class="grid gap-4 sm:grid-cols-2">
                            <label class="grid gap-1 text-xs font-bold">Phone number *<input v-model="profileForm.phone" type="tel" required maxlength="30" class="min-h-11 rounded-xl border border-stone-300 px-3 text-base font-normal"></label>
                            <label class="grid gap-1 text-xs font-bold">Email (optional)<input v-model="profileForm.email" type="email" maxlength="255" class="min-h-11 rounded-xl border border-stone-300 px-3 text-base font-normal"></label>
                        </div>
                        <label class="grid gap-1 text-xs font-bold">Village / City<input v-model="profileForm.village_city" maxlength="150" placeholder="e.g. Kotgarh, Shimla" class="min-h-11 rounded-xl border border-stone-300 px-3 text-base font-normal"></label>
                        <label class="grid gap-1 text-xs font-bold">Default Delivery Address<textarea v-model="profileForm.default_address" rows="3" maxlength="1000" placeholder="Poora address, Tehsil, District, Pincode" class="rounded-xl border border-stone-300 px-3 py-2 text-base font-normal"></textarea></label>
                        <button type="submit" :disabled="saving" class="min-h-12 justify-self-start rounded-xl bg-emerald-800 px-6 font-bold text-white disabled:opacity-50">{{ saving ? 'Saving…' : 'Save profile' }}</button>
                    </form>
                </section>

                <!-- PASSWORD & SECURITY -->
                <section v-else-if="section === 'security'" class="grid max-w-xl gap-5">
                    <div>
                        <h1 class="text-3xl font-bold tracking-tight">Change Password</h1>
                        <p class="mt-1 text-sm text-stone-600">Apne customer account ka password update karein.</p>
                    </div>
                    <form class="grid gap-4 rounded-3xl border border-stone-200 bg-white p-5 shadow-sm sm:p-6" @submit.prevent="savePassword">
                        <label class="grid gap-1 text-xs font-bold">Current password *<input v-model="passwordForm.current_password" type="password" required autocomplete="current-password" class="min-h-11 rounded-xl border border-stone-300 px-3 text-base font-normal"></label>
                        <label class="grid gap-1 text-xs font-bold">New password (min 6) *<input v-model="passwordForm.password" type="password" required minlength="6" autocomplete="new-password" class="min-h-11 rounded-xl border border-stone-300 px-3 text-base font-normal"></label>
                        <label class="grid gap-1 text-xs font-bold">Confirm new password *<input v-model="passwordForm.password_confirmation" type="password" required minlength="6" autocomplete="new-password" class="min-h-11 rounded-xl border border-stone-300 px-3 text-base font-normal"></label>
                        <button type="submit" :disabled="saving" class="min-h-12 justify-self-start rounded-xl bg-emerald-800 px-6 font-bold text-white disabled:opacity-50">{{ saving ? 'Updating…' : 'Update password' }}</button>
                    </form>
                </section>
            </main>
        </div>
    </div>
</template>
