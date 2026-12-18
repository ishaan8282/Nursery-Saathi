<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, reactive, ref } from 'vue';

interface Nursery {
    id: number;
    name: string;
    slug: string;
    phone: string | null;
    address: string | null;
    is_active: boolean;
    online_orders_enabled: boolean;
    cod_enabled: boolean;
    pickup_enabled: boolean;
    delivery_enabled: boolean;
    delivery_fee: string;
    razorpay_enabled: boolean;
    managers_count: number;
}

interface NurseryStats {
    items_total: number;
    active_items: number;
    bookings_total: number;
    online_orders_total: number;
    customers_total: number;
    delivered_revenue: string;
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

interface AdminUser {
    id: number;
    name: string;
    email: string | null;
    phone: string | null;
    role: 'super_admin' | 'manager' | 'customer';
    nursery_id: number | null;
    is_active: boolean;
    customer_profiles_count?: number;
    created_at?: string;
    nursery?: { id: number; name: string; slug: string } | null;
}

interface AdminBooking {
    id: number;
    order_number: string | null;
    booking_date: string;
    status: 'new' | 'confirmed' | 'delivered' | 'cancelled';
    source: string;
    fulfillment_type: 'pickup' | 'delivery' | null;
    payment_method: string | null;
    payment_status: string;
    total: string;
    paid: string;
    due: string;
    shipping_address: string | null;
    customer?: { id: number; name: string; phone: string };
    nursery?: { id: number; name: string; slug: string; phone: string | null };
    lines?: { id: number; item_description: string; quantity: number; rate: string; line_total: string }[];
}

interface AdminNurseryItem {
    id: number;
    variety: { id: number; fruit_type: string; name: string };
    type: 'plant' | 'budwood';
    age_label: string | null;
    unit: 'plant' | 'stick';
    price: string;
    stock: number;
    reserved_stock: number;
    available_stock: number;
    is_active: boolean;
}

interface DashboardSummary {
    nurseries_total: number;
    nurseries_active: number;
    nurseries_paused: number;
    customers_total: number;
    managers_total: number;
    super_admins_total: number;
    bookings_total: number;
    online_orders_total: number;
    delivered_revenue: string;
    online_orders_value: string;
    active_items_total: number;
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

const currentPath = ref(window.location.pathname);
const nurseryEditMatch = computed(() => currentPath.value.match(/^\/app\/admin\/nurseries\/(\d+)\/edit\/?$/));
const isNurseryCreate = computed(() => currentPath.value === '/app/admin/nurseries/create');
const isNurseryEdit = computed(() => nurseryEditMatch.value !== null);
const isNurseryForm = computed(() => isNurseryCreate.value || isNurseryEdit.value);
const isVarietiesPage = computed(() => currentPath.value.startsWith('/app/admin/varieties'));
const isVarietyCreate = computed(() => currentPath.value === '/app/admin/varieties/create');
const isUsersPage = computed(() => currentPath.value.startsWith('/app/admin/users'));
const isOrdersPage = computed(() => currentPath.value.startsWith('/app/admin/orders'));
const isDashboardPage = computed(() => currentPath.value === '/app/admin' || currentPath.value === '/app/admin/dashboard');

const activeSection = computed(() => {
    if (isDashboardPage.value) return 'dashboard';
    if (isUsersPage.value) return 'users';
    if (isOrdersPage.value) return 'orders';
    if (isVarietiesPage.value) return 'varieties';
    return 'nurseries';
});

const menuItems = [
    { key: 'dashboard', label: 'Dashboard', icon: '📊', href: '/app/admin/dashboard' },
    { key: 'nurseries', label: 'Nurseries', icon: '🏡', href: '/app/admin/nurseries' },
    { key: 'users', label: 'Users', icon: '👥', href: '/app/admin/users' },
    { key: 'orders', label: 'Orders', icon: '🧾', href: '/app/admin/orders' },
    { key: 'varieties', label: 'Varieties', icon: '🌱', href: '/app/admin/varieties' },
];

const loading = ref(false);
const saving = ref(false);
const errorMessage = ref('');
const successMessage = ref('');

// Dashboard state
const dashboardSummary = ref<DashboardSummary | null>(null);
const recentOnlineOrders = ref<AdminBooking[]>([]);
const recentNurseries = ref<Nursery[]>([]);

// Nurseries state
const nurseries = ref<Nursery[]>([]);
const nurseryPage = ref(1);
const nurseryLastPage = ref(1);
const nurseryTotal = ref(0);
const nurserySearch = ref('');
const nurseryStatus = ref<'all' | 'active' | 'inactive'>('all');

// Nursery control center state
const nurseryControlTab = ref<'profile' | 'managers' | 'items' | 'bookings'>('profile');
const editingNurseryStats = ref<NurseryStats | null>(null);
const nurseryForm = reactive({
    name: '',
    slug: '',
    phone: '',
    address: '',
    is_active: true,
    online_orders_enabled: true,
    cod_enabled: true,
    pickup_enabled: true,
    delivery_enabled: true,
    delivery_fee: 0,
    razorpay_enabled: false,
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
const showAddManagerForm = ref(false);
const newManagerForm = reactive({ name: '', email: '', password: '', password_confirmation: '' });
const nurseryItems = ref<AdminNurseryItem[]>([]);
const nurseryItemsPage = ref(1);
const nurseryItemsLastPage = ref(1);
const nurseryItemsTotal = ref(0);
const nurseryItemsSearch = ref('');
const nurseryBookings = ref<AdminBooking[]>([]);
const nurseryBookingsPage = ref(1);
const nurseryBookingsLastPage = ref(1);
const nurseryBookingsTotal = ref(0);
const nurseryBookingsSource = ref<'all' | 'online' | 'manual'>('all');

// Users state
const users = ref<AdminUser[]>([]);
const userPage = ref(1);
const userLastPage = ref(1);
const userTotal = ref(0);
const userRoleFilter = ref<'all' | 'customer' | 'manager' | 'super_admin'>('all');
const userStatusFilter = ref<'all' | 'active' | 'inactive'>('all');
const userSearch = ref('');
const showAddUserForm = ref(false);
const userCreateForm = reactive({
    role: 'manager' as 'manager' | 'super_admin',
    nursery_id: 0,
    name: '',
    email: '',
    phone: '',
    password: '',
    password_confirmation: '',
});
const userNurseryOptions = ref<Nursery[]>([]);
const inspectingUser = ref<AdminUser | null>(null);
const inspectingUserOrders = ref<AdminBooking[]>([]);
const userEditForm = reactive({
    name: '',
    email: '',
    phone: '',
    nursery_id: 0,
    is_active: true,
    password: '',
    password_confirmation: '',
});

// Orders state
const globalOrders = ref<AdminBooking[]>([]);
const ordersPage = ref(1);
const ordersLastPage = ref(1);
const ordersTotal = ref(0);
const ordersSourceFilter = ref<'all' | 'online' | 'manual'>('all');
const ordersStatusFilter = ref<'all' | 'new' | 'confirmed' | 'delivered' | 'cancelled'>('all');
const ordersSearch = ref('');
const ordersMonitorTab = ref<'orders' | 'returns'>('orders');
const globalReturns = ref<{
    id: number; return_number: string; status: string; reason: string;
    requested_refund_amount: string; refunded_amount: string;
    nursery?: { id: number; name: string } | null;
    booking?: { id: number; order_number: string | null };
    customer?: { id: number; name: string; phone: string };
}[]>([]);

// Varieties state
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
const varietyForm = reactive({ fruit_type: 'apple', name: '' });
const newFruitType = ref('');

let searchTimer: ReturnType<typeof setTimeout> | undefined;
let nurserySearchTimer: ReturnType<typeof setTimeout> | undefined;
let varietySearchTimer: ReturnType<typeof setTimeout> | undefined;
let nurseryRequestId = 0;
let varietyRequestId = 0;
let userRequestId = 0;
let orderRequestId = 0;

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

function navigateTo(path: string): void {
    if (path === currentPath.value) return;
    window.history.pushState({}, '', path);
    currentPath.value = path;
    errorMessage.value = '';
    inspectingUser.value = null;
    showAddUserForm.value = false;
    showAddManagerForm.value = false;
    nurseryControlTab.value = 'profile';
    window.scrollTo(0, 0);
    void loadCurrentSection();
}

function navigateFromLink(event: MouseEvent, path: string): void {
    if (event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
    event.preventDefault();
    navigateTo(path);
}

// Dashboard
async function loadDashboard(): Promise<void> {
    loading.value = true;
    errorMessage.value = '';
    try {
        const result = await request<{ data: { summary: DashboardSummary; recent_online_orders: AdminBooking[]; recent_nurseries: Nursery[] } }>('/api/admin/dashboard');
        dashboardSummary.value = result.data.summary;
        recentOnlineOrders.value = result.data.recent_online_orders;
        recentNurseries.value = result.data.recent_nurseries;
    } catch (error) {
        errorMessage.value = error instanceof Error ? error.message : 'Dashboard load nahi hua.';
    } finally {
        loading.value = false;
    }
}

// Nurseries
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
    const match = nurseryEditMatch.value;
    if (!isNurseryEdit.value || !match) {
        Object.assign(nurseryForm, {
            name: '',
            slug: '',
            phone: '',
            address: '',
            is_active: true,
            online_orders_enabled: true,
            cod_enabled: true,
            pickup_enabled: true,
            delivery_enabled: true,
            delivery_fee: 0,
            razorpay_enabled: false,
            manager: { name: '', email: '', password: '', password_confirmation: '' },
        });
        return;
    }

    loading.value = true;
    errorMessage.value = '';

    try {
        const [result, managerResult] = await Promise.all([
            request<{ data: Nursery; stats: NurseryStats }>(`/api/admin/nurseries/${match[1]}`),
            request<Page<ManagerAccount>>(`/api/admin/nurseries/${match[1]}/managers?per_page=100`),
        ]);
        Object.assign(nurseryForm, {
            name: result.data.name,
            slug: result.data.slug,
            phone: result.data.phone ?? '',
            address: result.data.address ?? '',
            is_active: result.data.is_active,
            online_orders_enabled: result.data.online_orders_enabled,
            cod_enabled: result.data.cod_enabled,
            pickup_enabled: result.data.pickup_enabled,
            delivery_enabled: result.data.delivery_enabled,
            delivery_fee: Number(result.data.delivery_fee),
            razorpay_enabled: result.data.razorpay_enabled,
        });
        editingNurseryStats.value = result.stats;
        managerAccounts.value = managerResult.data;
        if (managerAccounts.value.length > 0) selectManager(managerAccounts.value[0]);
        else selectedManagerId.value = null;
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
    const match = nurseryEditMatch.value;
    if (!match || selectedManagerId.value === null) return;
    saving.value = true;
    errorMessage.value = '';

    try {
        const result = await request<{ data: ManagerAccount }>(
            `/api/admin/nurseries/${match[1]}/managers/${selectedManagerId.value}`,
            { method: 'PATCH', body: JSON.stringify(managerForm) },
        );
        managerAccounts.value = managerAccounts.value.map((manager) => manager.id === result.data.id ? result.data : manager);
        selectManager(result.data);
        showSuccess('Manager account update ho gaya hai.');
    } catch (error) {
        errorMessage.value = error instanceof Error ? error.message : 'Manager account update nahi hua.';
    } finally {
        saving.value = false;
    }
}

async function createExtraManager(): Promise<void> {
    const match = nurseryEditMatch.value;
    if (!match) return;
    saving.value = true;
    errorMessage.value = '';

    try {
        const result = await request<{ data: ManagerAccount }>(
            `/api/admin/nurseries/${match[1]}/managers`,
            { method: 'POST', body: JSON.stringify(newManagerForm) },
        );
        managerAccounts.value = [...managerAccounts.value, result.data];
        selectManager(result.data);
        showAddManagerForm.value = false;
        Object.assign(newManagerForm, { name: '', email: '', password: '', password_confirmation: '' });
        showSuccess('Naya nursery manager add ho gaya.');
    } catch (error) {
        errorMessage.value = error instanceof Error ? error.message : 'Manager add nahi hua.';
    } finally {
        saving.value = false;
    }
}

async function deleteManagerAccount(manager: ManagerAccount): Promise<void> {
    const match = nurseryEditMatch.value;
    if (!match || !window.confirm(`${manager.name} ka manager account remove karein?`)) return;
    saving.value = true;
    errorMessage.value = '';

    try {
        await request(`/api/admin/nurseries/${match[1]}/managers/${manager.id}`, { method: 'DELETE' });
        managerAccounts.value = managerAccounts.value.filter((entry) => entry.id !== manager.id);
        selectedManagerId.value = managerAccounts.value[0]?.id ?? null;
        if (managerAccounts.value[0]) selectManager(managerAccounts.value[0]);
        showSuccess('Manager account remove ho gaya.');
    } catch (error) {
        errorMessage.value = error instanceof Error ? error.message : 'Manager remove nahi hua.';
    } finally {
        saving.value = false;
    }
}

async function loadNurseryItemsList(page = 1): Promise<void> {
    const match = nurseryEditMatch.value;
    if (!match) return;
    try {
        const query = new URLSearchParams({ page: String(page), per_page: '10' });
        if (nurseryItemsSearch.value.trim()) query.set('search', nurseryItemsSearch.value.trim());
        const result = await request<Page<AdminNurseryItem>>(`/api/admin/nurseries/${match[1]}/items?${query.toString()}`);
        nurseryItems.value = result.data;
        nurseryItemsPage.value = result.meta.current_page;
        nurseryItemsLastPage.value = result.meta.last_page;
        nurseryItemsTotal.value = result.meta.total;
    } catch (error) {
        errorMessage.value = error instanceof Error ? error.message : 'Nursery items load nahi hue.';
    }
}

async function toggleNurseryItemModeration(item: AdminNurseryItem): Promise<void> {
    const match = nurseryEditMatch.value;
    if (!match) return;
    saving.value = true;
    errorMessage.value = '';
    try {
        const result = await request<{ data: AdminNurseryItem }>(`/api/admin/nurseries/${match[1]}/items/${item.id}`, {
            method: 'PATCH',
            body: JSON.stringify({ is_active: !item.is_active }),
        });
        nurseryItems.value = nurseryItems.value.map((entry) => entry.id === item.id ? result.data : entry);
        showSuccess(`${item.variety.name} ${result.data.is_active ? 'active' : 'hidden'} kar diya gaya.`);
    } catch (error) {
        errorMessage.value = error instanceof Error ? error.message : 'Item status update nahi hua.';
    } finally {
        saving.value = false;
    }
}

async function loadNurseryBookingsList(page = 1): Promise<void> {
    const match = nurseryEditMatch.value;
    if (!match) return;
    try {
        const query = new URLSearchParams({ page: String(page), per_page: '10' });
        if (nurseryBookingsSource.value !== 'all') query.set('source', nurseryBookingsSource.value);
        const result = await request<Page<AdminBooking>>(`/api/admin/nurseries/${match[1]}/bookings?${query.toString()}`);
        nurseryBookings.value = result.data;
        nurseryBookingsPage.value = result.meta.current_page;
        nurseryBookingsLastPage.value = result.meta.last_page;
        nurseryBookingsTotal.value = result.meta.total;
    } catch (error) {
        errorMessage.value = error instanceof Error ? error.message : 'Nursery bookings load nahi hui.';
    }
}

function switchNurseryControlTab(tab: 'profile' | 'managers' | 'items' | 'bookings'): void {
    nurseryControlTab.value = tab;
    if (tab === 'items') void loadNurseryItemsList(1);
    else if (tab === 'bookings') void loadNurseryBookingsList(1);
}

async function saveNursery(): Promise<void> {
    saving.value = true;
    errorMessage.value = '';

    try {
        const match = nurseryEditMatch.value;
        if (isNurseryEdit.value && match) {
            await request(`/api/admin/nurseries/${match[1]}`, {
                method: 'PATCH',
                body: JSON.stringify({
                    name: nurseryForm.name,
                    slug: nurseryForm.slug,
                    phone: nurseryForm.phone || null,
                    address: nurseryForm.address || null,
                    is_active: nurseryForm.is_active,
                    online_orders_enabled: nurseryForm.online_orders_enabled,
                    cod_enabled: nurseryForm.cod_enabled,
                    pickup_enabled: nurseryForm.pickup_enabled,
                    delivery_enabled: nurseryForm.delivery_enabled,
                    delivery_fee: nurseryForm.delivery_fee,
                    razorpay_enabled: nurseryForm.razorpay_enabled,
                }),
            });
            showSuccess('Nursery details aur storefront controls save ho gaye.');
            return;
        }

        await request('/api/admin/nurseries', { method: 'POST', body: JSON.stringify(nurseryForm) });
        showSuccess('Nursery aur owner account create ho gaye hain.');
        navigateTo('/app/admin/nurseries');
    } catch (error) {
        errorMessage.value = error instanceof Error ? error.message : 'Nursery save nahi hui.';
    } finally {
        saving.value = false;
    }
}

// Users Section
async function loadUsers(page = userPage.value): Promise<void> {
    const requestId = ++userRequestId;
    loading.value = true;
    errorMessage.value = '';

    try {
        const query = new URLSearchParams({ page: String(page), per_page: '15' });
        if (userRoleFilter.value !== 'all') query.set('role', userRoleFilter.value);
        if (userStatusFilter.value !== 'all') query.set('is_active', String(userStatusFilter.value === 'active'));
        if (userSearch.value.trim()) query.set('search', userSearch.value.trim());

        const result = await request<Page<AdminUser>>(`/api/admin/users?${query.toString()}`);
        if (requestId !== userRequestId) return;

        users.value = result.data;
        userPage.value = result.meta.current_page;
        userLastPage.value = result.meta.last_page;
        userTotal.value = result.meta.total;
    } catch (error) {
        if (requestId === userRequestId) errorMessage.value = error instanceof Error ? error.message : 'Users load nahi hue.';
    } finally {
        if (requestId === userRequestId) loading.value = false;
    }
}

async function loadUserNurseryOptions(): Promise<void> {
    try {
        const result = await request<Page<Nursery>>('/api/admin/nurseries?per_page=100');
        userNurseryOptions.value = result.data;
        if (!userCreateForm.nursery_id && result.data.length > 0) {
            userCreateForm.nursery_id = result.data[0].id;
        }
    } catch {
        // Ignore non-blocking options error.
    }
}

function searchUsers(): void {
    clearTimeout(searchTimer);
    searchTimer = setTimeout(() => {
        void loadUsers(1);
    }, 300);
}

async function createUserAccount(): Promise<void> {
    saving.value = true;
    errorMessage.value = '';
    try {
        await request('/api/admin/users', {
            method: 'POST',
            body: JSON.stringify({
                ...userCreateForm,
                nursery_id: userCreateForm.role === 'manager' ? userCreateForm.nursery_id : null,
                phone: userCreateForm.phone || null,
            }),
        });
        showAddUserForm.value = false;
        Object.assign(userCreateForm, {
            role: 'manager',
            nursery_id: userNurseryOptions.value[0]?.id ?? 0,
            name: '',
            email: '',
            phone: '',
            password: '',
            password_confirmation: '',
        });
        showSuccess('Naya user account create ho gaya.');
        await loadUsers(1);
    } catch (error) {
        errorMessage.value = error instanceof Error ? error.message : 'User create nahi hua.';
    } finally {
        saving.value = false;
    }
}

async function inspectUser(user: AdminUser): Promise<void> {
    errorMessage.value = '';
    try {
        const response = await request<{ data: { user: AdminUser; orders: AdminBooking[] } }>(`/api/admin/users/${user.id}`);
        inspectingUser.value = response.data.user;
        inspectingUserOrders.value = response.data.orders;
        Object.assign(userEditForm, {
            name: response.data.user.name,
            email: response.data.user.email ?? '',
            phone: response.data.user.phone ?? '',
            nursery_id: response.data.user.nursery_id ?? 0,
            is_active: response.data.user.is_active,
            password: '',
            password_confirmation: '',
        });
    } catch (error) {
        errorMessage.value = error instanceof Error ? error.message : 'User details load nahi hue.';
    }
}

async function saveInspectedUser(): Promise<void> {
    if (!inspectingUser.value) return;
    saving.value = true;
    errorMessage.value = '';
    try {
        const response = await request<{ data: AdminUser }>(`/api/admin/users/${inspectingUser.value.id}`, {
            method: 'PATCH',
            body: JSON.stringify({
                name: userEditForm.name,
                email: userEditForm.email || null,
                phone: userEditForm.phone || null,
                nursery_id: inspectingUser.value.role === 'manager' ? userEditForm.nursery_id : null,
                is_active: userEditForm.is_active,
                password: userEditForm.password || null,
                password_confirmation: userEditForm.password_confirmation || null,
            }),
        });
        inspectingUser.value = response.data;
        userEditForm.password = '';
        userEditForm.password_confirmation = '';
        showSuccess('User account update ho gaya.');
        await loadUsers(userPage.value);
    } catch (error) {
        errorMessage.value = error instanceof Error ? error.message : 'User update nahi hua.';
    } finally {
        saving.value = false;
    }
}

async function quickToggleUserActive(user: AdminUser): Promise<void> {
    const nextActive = !user.is_active;
    if (!window.confirm(`${user.name} ko ${nextActive ? 'activate' : 'suspend'} karein?`)) return;
    saving.value = true;
    errorMessage.value = '';
    try {
        await request(`/api/admin/users/${user.id}`, {
            method: 'PATCH',
            body: JSON.stringify({
                name: user.name,
                email: user.email,
                phone: user.phone,
                nursery_id: user.nursery_id,
                is_active: nextActive,
            }),
        });
        showSuccess(`${user.name} ab ${nextActive ? 'Active' : 'Suspended'} hai.`);
        await loadUsers(userPage.value);
    } catch (error) {
        errorMessage.value = error instanceof Error ? error.message : 'User status update nahi hua.';
    } finally {
        saving.value = false;
    }
}

// Orders Section
async function loadGlobalOrders(page = ordersPage.value): Promise<void> {
    const requestId = ++orderRequestId;
    loading.value = true;
    errorMessage.value = '';
    try {
        const query = new URLSearchParams({ page: String(page), per_page: '15' });
        if (ordersSourceFilter.value !== 'all') query.set('source', ordersSourceFilter.value);
        if (ordersStatusFilter.value !== 'all') query.set('status', ordersStatusFilter.value);
        if (ordersSearch.value.trim()) query.set('search', ordersSearch.value.trim());

        const result = await request<Page<AdminBooking>>(`/api/admin/orders?${query.toString()}`);
        if (requestId !== orderRequestId) return;

        globalOrders.value = result.data;
        ordersPage.value = result.meta.current_page;
        ordersLastPage.value = result.meta.last_page;
        ordersTotal.value = result.meta.total;
    } catch (error) {
        if (requestId === orderRequestId) errorMessage.value = error instanceof Error ? error.message : 'Orders load nahi hue.';
    } finally {
        if (requestId === orderRequestId) loading.value = false;
    }
}

function searchGlobalOrders(): void {
    clearTimeout(searchTimer);
    searchTimer = setTimeout(() => {
        void loadGlobalOrders(1);
    }, 300);
}

async function loadGlobalReturns(): Promise<void> {
    loading.value = true;
    errorMessage.value = '';
    try {
        const result = await request<Page<typeof globalReturns.value[number]>>('/api/admin/returns');
        globalReturns.value = result.data;
    } catch (error) {
        errorMessage.value = error instanceof Error ? error.message : 'Returns load nahi hue.';
    } finally {
        loading.value = false;
    }
}

// Varieties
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
        varietyForm.name = '';
        showSuccess('Variety master mein add ho gayi hai.');
        navigateTo('/app/admin/varieties');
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

async function loadCurrentSection(): Promise<void> {
    if (isDashboardPage.value) {
        await loadDashboard();
    } else if (isUsersPage.value) {
        await Promise.all([loadUsers(1), loadUserNurseryOptions()]);
    } else if (isOrdersPage.value) {
        await loadGlobalOrders(1);
    } else if (isNurseryEdit.value || isNurseryCreate.value) {
        await loadNurseryForm();
    } else if (isVarietiesPage.value) {
        try {
            await Promise.all([loadVarietyNurseries(), loadFruitTypes()]);
        } catch (error) {
            errorMessage.value = error instanceof Error ? error.message : 'Nursery list load nahi hui.';
        }
    } else {
        await loadNurseries();
    }
}

function handlePopState(): void {
    currentPath.value = window.location.pathname;
    inspectingUser.value = null;
    errorMessage.value = '';
    void loadCurrentSection();
}

onMounted(() => {
    window.addEventListener('popstate', handlePopState);
    void loadCurrentSection();
});

onBeforeUnmount(() => {
    window.removeEventListener('popstate', handlePopState);
    if (searchTimer) clearTimeout(searchTimer);
    if (nurserySearchTimer) clearTimeout(nurserySearchTimer);
    if (varietySearchTimer) clearTimeout(varietySearchTimer);
});
</script>

<template>
    <div class="flex min-h-screen flex-col bg-stone-50">
        <header class="flex flex-wrap items-center justify-between gap-3 border-b border-stone-200 bg-white px-4 py-3 sm:px-6 lg:px-8">
            <a
                href="/app/admin/dashboard"
                class="flex min-h-11 items-center gap-3 text-lg font-bold tracking-tight text-emerald-950"
                @click="navigateFromLink($event, '/app/admin/dashboard')"
            >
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
                <p class="hidden px-3 pb-2 pt-1 text-xs font-bold uppercase tracking-wide text-stone-500 lg:block">Platform</p>
                <nav class="grid grid-cols-2 gap-1.5 sm:grid-cols-3 lg:grid-cols-1" aria-label="Super admin menu">
                    <a
                        v-for="item in menuItems"
                        :key="item.key"
                        :href="item.href"
                        :aria-current="activeSection === item.key ? 'page' : undefined"
                        class="flex min-h-12 items-center gap-3 rounded-xl px-3 text-sm font-bold"
                        :class="activeSection === item.key ? 'bg-emerald-50 text-emerald-950' : 'text-stone-600 hover:bg-stone-50'"
                        @click="navigateFromLink($event, item.href)"
                    >
                        <span aria-hidden="true">{{ item.icon }}</span> {{ item.label }}
                    </a>
                </nav>
            </aside>

            <main class="min-w-0">
                <div v-if="successMessage" class="mb-5 flex items-start justify-between gap-3 rounded-2xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-semibold text-emerald-950" role="status">
                    <span>{{ successMessage }}</span>
                    <button type="button" class="shrink-0 px-2 text-lg leading-none" aria-label="Dismiss message" @click="successMessage = ''">×</button>
                </div>
                <p v-if="errorMessage" class="mb-5 rounded-2xl border border-red-200 bg-red-50 px-4 py-3 text-sm leading-6 text-red-900" role="alert">{{ errorMessage }}</p>

                <!-- DASHBOARD -->
                <section v-if="isDashboardPage" class="grid content-start gap-5">
                    <div>
                        <p class="text-sm font-semibold text-emerald-800">Platform Overview</p>
                        <h1 class="mt-1 text-3xl font-bold tracking-tight">Super Admin Dashboard</h1>
                        <p class="mt-1 text-sm text-stone-600">Sabhi nurseries, registered users aur online orders ka live summary.</p>
                    </div>
                    <div v-if="loading && !dashboardSummary" class="py-12 text-center text-stone-600">Dashboard load ho raha hai…</div>
                    <template v-else-if="dashboardSummary">
                        <div class="grid grid-cols-2 gap-3 xl:grid-cols-3">
                            <article class="rounded-2xl border border-stone-200 bg-white p-4 shadow-sm">
                                <p class="text-xs font-semibold text-stone-500">Nurseries</p>
                                <p class="mt-1 text-2xl font-extrabold text-stone-950">{{ dashboardSummary.nurseries_total }}</p>
                                <p class="mt-1 text-xs text-emerald-800">{{ dashboardSummary.nurseries_active }} active · {{ dashboardSummary.nurseries_paused }} paused</p>
                            </article>
                            <article class="rounded-2xl border border-stone-200 bg-white p-4 shadow-sm">
                                <p class="text-xs font-semibold text-stone-500">Registered Customers</p>
                                <p class="mt-1 text-2xl font-extrabold text-stone-950">{{ dashboardSummary.customers_total }}</p>
                                <p class="mt-1 text-xs text-stone-600">{{ dashboardSummary.managers_total }} managers · {{ dashboardSummary.super_admins_total }} admins</p>
                            </article>
                            <article class="rounded-2xl border border-stone-200 bg-white p-4 shadow-sm">
                                <p class="text-xs font-semibold text-stone-500">Online Orders</p>
                                <p class="mt-1 text-2xl font-extrabold text-emerald-950">{{ dashboardSummary.online_orders_total }}</p>
                                <p class="mt-1 text-xs text-stone-600">₹{{ formatInr(dashboardSummary.online_orders_value) }} order value</p>
                            </article>
                            <article class="rounded-2xl border border-stone-200 bg-white p-4 shadow-sm">
                                <p class="text-xs font-semibold text-stone-500">Total Bookings</p>
                                <p class="mt-1 text-2xl font-extrabold text-stone-950">{{ dashboardSummary.bookings_total }}</p>
                                <p class="mt-1 text-xs text-stone-600">Online + Manual</p>
                            </article>
                            <article class="rounded-2xl border border-stone-200 bg-white p-4 shadow-sm">
                                <p class="text-xs font-semibold text-stone-500">Delivered Revenue</p>
                                <p class="mt-1 text-2xl font-extrabold text-stone-950">₹{{ formatInr(dashboardSummary.delivered_revenue) }}</p>
                                <p class="mt-1 text-xs text-stone-600">Completed deliveries</p>
                            </article>
                            <article class="rounded-2xl border border-stone-200 bg-white p-4 shadow-sm">
                                <p class="text-xs font-semibold text-stone-500">Live Stock Items</p>
                                <p class="mt-1 text-2xl font-extrabold text-stone-950">{{ dashboardSummary.active_items_total }}</p>
                                <p class="mt-1 text-xs text-stone-600">Across all nurseries</p>
                            </article>
                        </div>

                        <div class="grid gap-4 xl:grid-cols-2">
                            <section class="grid gap-3 rounded-3xl border border-stone-200 bg-white p-4 shadow-sm">
                                <div class="flex items-center justify-between">
                                    <h2 class="font-bold text-stone-950">Recent Online Orders</h2>
                                    <a href="/app/admin/orders" class="text-xs font-bold text-emerald-800" @click="navigateFromLink($event, '/app/admin/orders')">View all →</a>
                                </div>
                                <p v-if="recentOnlineOrders.length === 0" class="py-6 text-center text-sm text-stone-600">Abhi koi online order nahi aaya.</p>
                                <ul v-else class="grid gap-2.5">
                                    <li v-for="order in recentOnlineOrders" :key="order.id" class="flex items-center justify-between gap-3 rounded-2xl border border-stone-100 p-3 text-sm">
                                        <div class="min-w-0">
                                            <p class="truncate font-bold">{{ order.order_number ?? `#${order.id}` }} · {{ order.customer?.name }}</p>
                                            <p class="truncate text-xs text-stone-600">{{ order.nursery?.name }} · {{ order.booking_date }}</p>
                                        </div>
                                        <div class="text-right">
                                            <p class="font-bold">₹{{ formatInr(order.total) }}</p>
                                            <span class="rounded-full bg-emerald-100 px-2 py-0.5 text-[11px] font-bold capitalize text-emerald-900">{{ order.status }}</span>
                                        </div>
                                    </li>
                                </ul>
                            </section>

                            <section class="grid gap-3 rounded-3xl border border-stone-200 bg-white p-4 shadow-sm">
                                <div class="flex items-center justify-between">
                                    <h2 class="font-bold text-stone-950">Recent Nurseries</h2>
                                    <a href="/app/admin/nurseries" class="text-xs font-bold text-emerald-800" @click="navigateFromLink($event, '/app/admin/nurseries')">Manage all →</a>
                                </div>
                                <ul class="grid gap-2.5">
                                    <li v-for="nursery in recentNurseries" :key="nursery.id" class="flex items-center justify-between gap-3 rounded-2xl border border-stone-100 p-3 text-sm">
                                        <div class="min-w-0">
                                            <p class="truncate font-bold">{{ nursery.name }}</p>
                                            <p class="truncate text-xs text-stone-600">/n/{{ nursery.slug }} · {{ nursery.managers_count }} manager(s)</p>
                                        </div>
                                        <a :href="`/app/admin/nurseries/${nursery.id}/edit`" class="rounded-lg border border-stone-300 px-3 py-1.5 text-xs font-bold" @click="navigateFromLink($event, `/app/admin/nurseries/${nursery.id}/edit`)">Control</a>
                                    </li>
                                </ul>
                            </section>
                        </div>
                    </template>
                </section>

                <!-- NURSERIES LIST -->
                <section v-else-if="activeSection === 'nurseries' && !isNurseryForm" class="grid content-start gap-5">
                    <div class="flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
                        <div>
                            <p class="text-sm font-semibold text-emerald-800">Super Admin</p>
                            <h1 class="mt-1 text-3xl font-bold tracking-tight">Nurseries</h1>
                            <p class="mt-1 text-sm text-stone-600">{{ nurseryTotal }} nursery accounts</p>
                        </div>
                        <a href="/app/admin/nurseries/create" class="inline-flex min-h-12 items-center justify-center rounded-xl bg-emerald-800 px-5 font-bold text-white" @click="navigateFromLink($event, '/app/admin/nurseries/create')">+ Add nursery</a>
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
                            <ul class="grid gap-3 sm:hidden">
                                <li v-for="nursery in nurseries" :key="nursery.id" class="grid gap-3 rounded-2xl border border-stone-200 p-4">
                                    <div class="flex items-start justify-between gap-3">
                                        <div class="min-w-0">
                                            <p class="font-bold">{{ nursery.name }}</p>
                                            <p class="mt-1 break-all text-xs text-stone-600">/n/{{ nursery.slug }}</p>
                                        </div>
                                        <span class="shrink-0 rounded-full px-2.5 py-1 text-xs font-bold" :class="nursery.is_active ? 'bg-emerald-100 text-emerald-900' : 'bg-stone-200 text-stone-700'">{{ nursery.is_active ? 'Active' : 'Inactive' }}</span>
                                    </div>
                                    <p class="text-sm text-stone-600">{{ nursery.phone || 'No phone' }} · {{ nursery.managers_count }} owner(s) · {{ nursery.online_orders_enabled ? 'Store ON' : 'Store OFF' }}</p>
                                    <div class="grid grid-cols-2 gap-2 border-t border-stone-100 pt-3">
                                        <a :href="`/app/admin/nurseries/${nursery.id}/edit`" class="inline-flex min-h-11 items-center justify-center rounded-xl border border-stone-300 text-sm font-bold" @click="navigateFromLink($event, `/app/admin/nurseries/${nursery.id}/edit`)">Manage control</a>
                                        <button type="button" :disabled="saving" class="min-h-11 rounded-xl text-sm font-bold disabled:opacity-50" :class="nursery.is_active ? 'text-amber-800' : 'text-emerald-800'" @click="toggleNursery(nursery)">{{ nursery.is_active ? 'Pause nursery' : 'Activate' }}</button>
                                    </div>
                                </li>
                            </ul>
                            <div class="hidden overflow-x-auto sm:block">
                                <table class="w-full min-w-[740px] border-collapse text-left text-sm">
                                    <thead><tr class="border-b border-stone-200 text-xs uppercase tracking-wide text-stone-500"><th class="px-3 py-3">Nursery</th><th class="px-3 py-3">Storefront</th><th class="px-3 py-3">Owners</th><th class="px-3 py-3">Status</th><th class="px-3 py-3 text-right">Actions</th></tr></thead>
                                    <tbody>
                                        <tr v-for="nursery in nurseries" :key="nursery.id" class="border-b border-stone-100 last:border-0">
                                            <td class="px-3 py-4"><p class="font-bold">{{ nursery.name }}</p><p class="mt-1 text-xs text-stone-500">/n/{{ nursery.slug }} · {{ nursery.phone || 'No phone' }}</p></td>
                                            <td class="px-3 py-4 text-xs">
                                                <span class="rounded-full px-2 py-0.5 font-bold" :class="nursery.online_orders_enabled ? 'bg-emerald-50 text-emerald-900' : 'bg-stone-100 text-stone-600'">{{ nursery.online_orders_enabled ? 'Online ON' : 'Catalogue only' }}</span>
                                                <p class="mt-1 text-stone-500">{{ nursery.pickup_enabled ? 'Pickup' : '' }}{{ nursery.pickup_enabled && nursery.delivery_enabled ? ' + ' : '' }}{{ nursery.delivery_enabled ? 'Delivery' : '' }}</p>
                                            </td>
                                            <td class="px-3 py-4">{{ nursery.managers_count }}</td>
                                            <td class="px-3 py-4"><span class="rounded-full px-2.5 py-1 text-xs font-bold" :class="nursery.is_active ? 'bg-emerald-100 text-emerald-900' : 'bg-stone-200 text-stone-700'">{{ nursery.is_active ? 'Active' : 'Inactive' }}</span></td>
                                            <td class="px-3 py-4"><div class="flex justify-end gap-2"><a :href="`/app/admin/nurseries/${nursery.id}/edit`" class="inline-flex min-h-10 items-center rounded-lg border border-stone-300 px-3 text-xs font-bold" @click="navigateFromLink($event, `/app/admin/nurseries/${nursery.id}/edit`)">Manage</a><button type="button" :disabled="saving" class="min-h-10 rounded-lg px-3 text-xs font-bold disabled:opacity-50" :class="nursery.is_active ? 'text-amber-800' : 'text-emerald-800'" @click="toggleNursery(nursery)">{{ nursery.is_active ? 'Pause' : 'Activate' }}</button></div></td>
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

                <!-- NURSERY CREATE / DEEP CONTROL CENTER -->
                <section v-else-if="isNurseryForm" class="grid max-w-4xl gap-5">
                    <div class="flex flex-wrap items-end justify-between gap-3">
                        <div>
                            <a href="/app/admin/nurseries" class="text-sm font-bold text-emerald-800" @click="navigateFromLink($event, '/app/admin/nurseries')">← Back to nurseries</a>
                            <h1 class="mt-3 text-3xl font-bold tracking-tight">{{ isNurseryEdit ? nurseryForm.name || 'Nursery Control Center' : 'Add a nursery' }}</h1>
                            <p class="mt-1 text-sm leading-6 text-stone-600">{{ isNurseryEdit ? 'Nursery profile, storefront overrides, managers, stock moderation aur orders control karein.' : 'Nursery aur owner account ek saath banayein.' }}</p>
                        </div>
                        <a
                            v-if="isNurseryEdit && nurseryForm.slug"
                            :href="`/n/${nurseryForm.slug}`"
                            target="_blank"
                            rel="noopener"
                            class="inline-flex min-h-11 items-center rounded-xl border border-emerald-800 px-4 text-sm font-bold text-emerald-900"
                        >Open public store ↗</a>
                    </div>

                    <div v-if="loading" class="py-8 text-center text-stone-600" role="status">Nursery details load ho rahi hain…</div>

                    <template v-else>
                        <div v-if="isNurseryEdit && editingNurseryStats" class="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-6">
                            <article class="rounded-2xl border bg-white p-3"><p class="text-[11px] font-semibold text-stone-500">Total items</p><p class="mt-1 text-xl font-extrabold">{{ editingNurseryStats.items_total }}</p></article>
                            <article class="rounded-2xl border bg-white p-3"><p class="text-[11px] font-semibold text-stone-500">Live items</p><p class="mt-1 text-xl font-extrabold text-emerald-900">{{ editingNurseryStats.active_items }}</p></article>
                            <article class="rounded-2xl border bg-white p-3"><p class="text-[11px] font-semibold text-stone-500">Bookings</p><p class="mt-1 text-xl font-extrabold">{{ editingNurseryStats.bookings_total }}</p></article>
                            <article class="rounded-2xl border bg-white p-3"><p class="text-[11px] font-semibold text-stone-500">Online orders</p><p class="mt-1 text-xl font-extrabold text-emerald-900">{{ editingNurseryStats.online_orders_total }}</p></article>
                            <article class="rounded-2xl border bg-white p-3"><p class="text-[11px] font-semibold text-stone-500">Customers</p><p class="mt-1 text-xl font-extrabold">{{ editingNurseryStats.customers_total }}</p></article>
                            <article class="rounded-2xl border bg-white p-3"><p class="text-[11px] font-semibold text-stone-500">Delivered</p><p class="mt-1 text-lg font-extrabold">₹{{ formatInr(editingNurseryStats.delivered_revenue) }}</p></article>
                        </div>

                        <div v-if="isNurseryEdit" class="grid grid-cols-2 gap-1.5 rounded-2xl bg-stone-200/70 p-1.5 sm:grid-cols-4">
                            <button type="button" class="min-h-11 rounded-xl px-3 text-xs font-bold sm:text-sm" :class="nurseryControlTab === 'profile' ? 'bg-white text-emerald-950 shadow-sm' : 'text-stone-700'" @click="switchNurseryControlTab('profile')">Profile & Store</button>
                            <button type="button" class="min-h-11 rounded-xl px-3 text-xs font-bold sm:text-sm" :class="nurseryControlTab === 'managers' ? 'bg-white text-emerald-950 shadow-sm' : 'text-stone-700'" @click="switchNurseryControlTab('managers')">Managers ({{ managerAccounts.length }})</button>
                            <button type="button" class="min-h-11 rounded-xl px-3 text-xs font-bold sm:text-sm" :class="nurseryControlTab === 'items' ? 'bg-white text-emerald-950 shadow-sm' : 'text-stone-700'" @click="switchNurseryControlTab('items')">Stock Moderation</button>
                            <button type="button" class="min-h-11 rounded-xl px-3 text-xs font-bold sm:text-sm" :class="nurseryControlTab === 'bookings' ? 'bg-white text-emerald-950 shadow-sm' : 'text-stone-700'" @click="switchNurseryControlTab('bookings')">Orders & Bookings</button>
                        </div>

                        <!-- Profile & Storefront Overrides -->
                        <form v-if="!isNurseryEdit || nurseryControlTab === 'profile'" class="grid gap-4 rounded-3xl border border-stone-200 bg-white p-5 shadow-sm sm:p-7" @submit.prevent="saveNursery">
                            <label class="grid gap-2 text-sm font-bold">Nursery name
                                <input v-model="nurseryForm.name" required maxlength="255" class="min-h-12 rounded-xl border border-stone-300 px-4 text-base font-normal">
                            </label>
                            <label class="grid gap-2 text-sm font-bold">Public page name
                                <input v-model="nurseryForm.slug" required maxlength="100" pattern="[A-Za-z0-9_-]+" class="min-h-12 rounded-xl border border-stone-300 px-4 text-base font-normal">
                                <span class="text-xs font-normal text-stone-500">Public link: /n/{{ nurseryForm.slug || 'your-nursery' }}</span>
                            </label>
                            <div class="grid gap-4 sm:grid-cols-2">
                                <label class="grid gap-2 text-sm font-bold">Phone (optional)
                                    <input v-model="nurseryForm.phone" type="tel" maxlength="30" class="min-h-12 rounded-xl border border-stone-300 px-4 text-base font-normal">
                                </label>
                                <label v-if="isNurseryEdit" class="grid gap-2 text-sm font-bold">Nursery status
                                    <select v-model="nurseryForm.is_active" class="min-h-12 rounded-xl border border-stone-300 bg-white px-4 text-base font-normal">
                                        <option :value="true">Active</option>
                                        <option :value="false">Paused</option>
                                    </select>
                                </label>
                            </div>
                            <label class="grid gap-2 text-sm font-bold">Address (optional)
                                <textarea v-model="nurseryForm.address" rows="3" class="rounded-xl border border-stone-300 px-4 py-3 text-base font-normal"></textarea>
                            </label>

                            <div v-if="isNurseryEdit" class="grid gap-3 rounded-2xl border border-stone-200 bg-stone-50 p-4">
                                <p class="text-sm font-bold text-stone-950">Storefront & eCommerce Controls (Admin Override)</p>
                                <div class="grid gap-2 sm:grid-cols-2">
                                    <label class="flex min-h-10 items-center gap-2 text-sm font-semibold"><input v-model="nurseryForm.online_orders_enabled" type="checkbox" class="size-5"> Online Cart & Checkout ON</label>
                                    <label class="flex min-h-10 items-center gap-2 text-sm font-semibold"><input v-model="nurseryForm.cod_enabled" type="checkbox" class="size-5"> COD / Pay at Nursery ON</label>
                                    <label class="flex min-h-10 items-center gap-2 text-sm font-semibold"><input v-model="nurseryForm.pickup_enabled" type="checkbox" class="size-5"> Self-Pickup ON</label>
                                    <label class="flex min-h-10 items-center gap-2 text-sm font-semibold"><input v-model="nurseryForm.delivery_enabled" type="checkbox" class="size-5"> Home Delivery ON</label>
                                    <label class="flex min-h-10 items-center gap-2 text-sm font-semibold"><input v-model="nurseryForm.razorpay_enabled" type="checkbox" class="size-5"> Razorpay Allowed</label>
                                </div>
                                <label v-if="nurseryForm.delivery_enabled" class="grid gap-1 text-xs font-bold sm:max-w-xs">
                                    Delivery fee (₹)
                                    <input v-model.number="nurseryForm.delivery_fee" type="number" min="0" step="0.01" class="min-h-10 rounded-lg border bg-white px-3 text-sm font-normal">
                                </label>
                            </div>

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
                            <button type="submit" :disabled="saving" class="min-h-14 rounded-xl bg-emerald-800 px-5 text-base font-bold text-white disabled:cursor-wait disabled:opacity-60">{{ saving ? 'Saving…' : isNurseryEdit ? 'Save profile & store settings' : 'Create nursery and owner' }}</button>
                        </form>

                        <!-- Managers Tab -->
                        <section v-else-if="nurseryControlTab === 'managers'" class="grid gap-4 rounded-3xl border border-stone-200 bg-white p-5 shadow-sm sm:p-7">
                            <div class="flex flex-wrap items-start justify-between gap-3">
                                <div>
                                    <h2 class="text-xl font-bold">Nursery managers</h2>
                                    <p class="mt-1 text-sm text-stone-600">Managers add, edit, suspend ya password reset karein.</p>
                                </div>
                                <button type="button" class="min-h-11 rounded-xl bg-emerald-800 px-4 text-sm font-bold text-white" @click="showAddManagerForm = !showAddManagerForm">{{ showAddManagerForm ? 'Close' : '+ Add manager' }}</button>
                            </div>

                            <form v-if="showAddManagerForm" class="grid gap-3 rounded-2xl border border-emerald-200 bg-emerald-50/50 p-4 sm:grid-cols-2" @submit.prevent="createExtraManager">
                                <label class="grid gap-1 text-xs font-bold">Name<input v-model="newManagerForm.name" required maxlength="255" class="min-h-11 rounded-lg border bg-white px-3 text-base font-normal"></label>
                                <label class="grid gap-1 text-xs font-bold">Email<input v-model="newManagerForm.email" type="email" required maxlength="255" class="min-h-11 rounded-lg border bg-white px-3 text-base font-normal"></label>
                                <label class="grid gap-1 text-xs font-bold">Password (min 12)<input v-model="newManagerForm.password" type="password" required minlength="12" autocomplete="new-password" class="min-h-11 rounded-lg border bg-white px-3 text-base font-normal"></label>
                                <label class="grid gap-1 text-xs font-bold">Confirm password<input v-model="newManagerForm.password_confirmation" type="password" required minlength="12" autocomplete="new-password" class="min-h-11 rounded-lg border bg-white px-3 text-base font-normal"></label>
                                <button type="submit" :disabled="saving" class="min-h-11 rounded-xl bg-emerald-800 px-4 font-bold text-white sm:col-span-2">{{ saving ? 'Creating…' : 'Create manager' }}</button>
                            </form>

                            <div v-if="managerAccounts.length === 0" class="rounded-2xl bg-stone-50 px-4 py-6 text-center text-sm text-stone-600">Is nursery ke liye manager account nahi mila.</div>
                            <template v-else>
                                <div class="grid gap-2">
                                    <div v-for="manager in managerAccounts" :key="manager.id" class="flex flex-wrap items-center justify-between gap-2 rounded-xl border p-3" :class="selectedManagerId === manager.id ? 'border-emerald-700 bg-emerald-50' : 'border-stone-200 bg-white'">
                                        <button type="button" class="min-w-0 flex-1 text-left" @click="selectManager(manager)">
                                            <span class="block truncate text-sm font-bold">{{ manager.name }}</span>
                                            <span class="block truncate text-xs text-stone-600">{{ manager.email }}</span>
                                        </button>
                                        <div class="flex items-center gap-2">
                                            <span class="rounded-full px-2.5 py-1 text-xs font-bold" :class="manager.is_active ? 'bg-emerald-100 text-emerald-900' : 'bg-stone-200 text-stone-700'">{{ manager.is_active ? 'Active' : 'Inactive' }}</span>
                                            <button type="button" class="text-xs font-bold text-red-700 underline" @click="deleteManagerAccount(manager)">Remove</button>
                                        </div>
                                    </div>
                                </div>
                                <form v-if="selectedManagerId !== null" class="grid gap-4 border-t border-stone-200 pt-4 sm:grid-cols-2" @submit.prevent="saveManager">
                                    <label class="grid gap-1 text-xs font-bold">Manager name<input v-model="managerForm.name" required maxlength="255" class="min-h-11 rounded-xl border border-stone-300 px-3 text-base font-normal"></label>
                                    <label class="grid gap-1 text-xs font-bold">Manager email<input v-model="managerForm.email" type="email" required maxlength="255" class="min-h-11 rounded-xl border border-stone-300 px-3 text-base font-normal"></label>
                                    <label class="grid gap-1 text-xs font-bold sm:col-span-2">Account status
                                        <select v-model="managerForm.is_active" class="min-h-11 rounded-xl border border-stone-300 bg-white px-3 text-base font-normal"><option :value="true">Active</option><option :value="false">Paused</option></select>
                                    </label>
                                    <label class="grid gap-1 text-xs font-bold">New password (optional)<input v-model="managerForm.password" type="password" minlength="12" autocomplete="new-password" placeholder="At least 12 characters" class="min-h-11 rounded-xl border border-stone-300 px-3 text-base font-normal"></label>
                                    <label class="grid gap-1 text-xs font-bold">Repeat new password<input v-model="managerForm.password_confirmation" type="password" minlength="12" autocomplete="new-password" class="min-h-11 rounded-xl border border-stone-300 px-3 text-base font-normal"></label>
                                    <button type="submit" :disabled="saving" class="min-h-12 rounded-xl bg-emerald-800 px-5 font-bold text-white disabled:opacity-60 sm:col-span-2">{{ saving ? 'Saving…' : 'Save manager changes' }}</button>
                                </form>
                            </template>
                        </section>

                        <!-- Stock Moderation Tab -->
                        <section v-else-if="nurseryControlTab === 'items'" class="grid gap-4 rounded-3xl border border-stone-200 bg-white p-5 shadow-sm">
                            <div class="flex flex-wrap items-end justify-between gap-3">
                                <div>
                                    <h2 class="text-xl font-bold">Stock moderation ({{ nurseryItemsTotal }})</h2>
                                    <p class="text-xs text-stone-600">Kisi galat ya spam item ko public storefront se hide/show karein.</p>
                                </div>
                                <input v-model="nurseryItemsSearch" type="search" placeholder="Search variety" class="min-h-11 rounded-xl border px-3 text-sm" @input="loadNurseryItemsList(1)">
                            </div>
                            <p v-if="nurseryItems.length === 0" class="py-8 text-center text-sm text-stone-600">Is nursery mein koi stock item nahi hai.</p>
                            <ul v-else class="grid gap-2.5">
                                <li v-for="item in nurseryItems" :key="item.id" class="flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-stone-200 p-3.5 text-sm">
                                    <div>
                                        <p class="font-bold">{{ item.variety.name }} <span class="font-normal capitalize text-stone-500">· {{ item.variety.fruit_type }}</span></p>
                                        <p class="text-xs text-stone-600">{{ item.type === 'plant' ? `${item.age_label} plant` : 'Budwood' }} · ₹{{ formatInr(item.price) }} · {{ item.available_stock }} available ({{ item.reserved_stock }} reserved)</p>
                                    </div>
                                    <button type="button" :disabled="saving" class="min-h-10 rounded-lg border px-3 text-xs font-bold" :class="item.is_active ? 'border-amber-300 text-amber-900' : 'border-emerald-300 text-emerald-900'" @click="toggleNurseryItemModeration(item)">
                                        {{ item.is_active ? 'Hide item' : 'Show item' }}
                                    </button>
                                </li>
                            </ul>
                            <nav v-if="nurseryItemsLastPage > 1" class="flex justify-between border-t pt-3 text-xs">
                                <span>Page {{ nurseryItemsPage }} of {{ nurseryItemsLastPage }}</span>
                                <div class="flex gap-2">
                                    <button type="button" :disabled="nurseryItemsPage <= 1" class="rounded-lg border px-3 py-1.5 font-bold" @click="loadNurseryItemsList(nurseryItemsPage - 1)">Prev</button>
                                    <button type="button" :disabled="nurseryItemsPage >= nurseryItemsLastPage" class="rounded-lg border px-3 py-1.5 font-bold" @click="loadNurseryItemsList(nurseryItemsPage + 1)">Next</button>
                                </div>
                            </nav>
                        </section>

                        <!-- Nursery Bookings Tab -->
                        <section v-else-if="nurseryControlTab === 'bookings'" class="grid gap-4 rounded-3xl border border-stone-200 bg-white p-5 shadow-sm">
                            <div class="flex flex-wrap items-center justify-between gap-3">
                                <h2 class="text-xl font-bold">Orders & bookings ({{ nurseryBookingsTotal }})</h2>
                                <select v-model="nurseryBookingsSource" class="min-h-11 rounded-xl border bg-white px-3 text-sm" @change="loadNurseryBookingsList(1)">
                                    <option value="all">All sources</option>
                                    <option value="online">Online orders</option>
                                    <option value="manual">Manual bookings</option>
                                </select>
                            </div>
                            <p v-if="nurseryBookings.length === 0" class="py-8 text-center text-sm text-stone-600">Koi booking/order nahi mila.</p>
                            <ul v-else class="grid gap-2.5">
                                <li v-for="booking in nurseryBookings" :key="booking.id" class="grid gap-1.5 rounded-2xl border border-stone-200 p-3.5 text-sm">
                                    <div class="flex flex-wrap items-center justify-between gap-2">
                                        <b>{{ booking.order_number ?? `#${booking.id}` }} · {{ booking.customer?.name }} ({{ booking.customer?.phone }})</b>
                                        <span class="rounded-full bg-stone-100 px-2.5 py-0.5 text-xs font-bold capitalize">{{ booking.source }} · {{ booking.status }}</span>
                                    </div>
                                    <p class="text-xs text-stone-600">{{ booking.booking_date }} · Total ₹{{ formatInr(booking.total) }} · Paid ₹{{ formatInr(booking.paid) }} · Due ₹{{ formatInr(booking.due) }}</p>
                                </li>
                            </ul>
                            <nav v-if="nurseryBookingsLastPage > 1" class="flex justify-between border-t pt-3 text-xs">
                                <span>Page {{ nurseryBookingsPage }} of {{ nurseryBookingsLastPage }}</span>
                                <div class="flex gap-2">
                                    <button type="button" :disabled="nurseryBookingsPage <= 1" class="rounded-lg border px-3 py-1.5 font-bold" @click="loadNurseryBookingsList(nurseryBookingsPage - 1)">Prev</button>
                                    <button type="button" :disabled="nurseryBookingsPage >= nurseryBookingsLastPage" class="rounded-lg border px-3 py-1.5 font-bold" @click="loadNurseryBookingsList(nurseryBookingsPage + 1)">Next</button>
                                </div>
                            </nav>
                        </section>
                    </template>
                </section>

                <!-- USERS MANAGEMENT SECTION -->
                <section v-else-if="isUsersPage" class="grid content-start gap-5">
                    <div class="flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
                        <div>
                            <p class="text-sm font-semibold text-emerald-800">Platform Directory</p>
                            <h1 class="mt-1 text-3xl font-bold tracking-tight">Users</h1>
                            <p class="mt-1 text-sm text-stone-600">{{ userTotal }} total accounts (Customers, Managers & Admins)</p>
                        </div>
                        <button type="button" class="min-h-12 rounded-xl bg-emerald-800 px-5 font-bold text-white" @click="showAddUserForm = !showAddUserForm">{{ showAddUserForm ? 'Close form' : '+ Add Admin / Manager' }}</button>
                    </div>

                    <form v-if="showAddUserForm" class="grid gap-3 rounded-3xl border border-stone-200 bg-white p-5 shadow-sm sm:grid-cols-2" @submit.prevent="createUserAccount">
                        <h2 class="text-lg font-bold sm:col-span-2">Create Manager or Super Admin</h2>
                        <label class="grid gap-1 text-xs font-bold">Role
                            <select v-model="userCreateForm.role" class="min-h-11 rounded-xl border bg-white px-3 text-sm font-normal">
                                <option value="manager">Nursery Manager</option>
                                <option value="super_admin">Super Admin</option>
                            </select>
                        </label>
                        <label v-if="userCreateForm.role === 'manager'" class="grid gap-1 text-xs font-bold">Assign Nursery
                            <select v-model.number="userCreateForm.nursery_id" required class="min-h-11 rounded-xl border bg-white px-3 text-sm font-normal">
                                <option v-for="nursery in userNurseryOptions" :key="nursery.id" :value="nursery.id">{{ nursery.name }}</option>
                            </select>
                        </label>
                        <label class="grid gap-1 text-xs font-bold">Full name<input v-model="userCreateForm.name" required maxlength="255" class="min-h-11 rounded-xl border px-3 text-base font-normal"></label>
                        <label class="grid gap-1 text-xs font-bold">Email<input v-model="userCreateForm.email" type="email" required maxlength="255" class="min-h-11 rounded-xl border px-3 text-base font-normal"></label>
                        <label class="grid gap-1 text-xs font-bold">Phone (optional)<input v-model="userCreateForm.phone" type="tel" maxlength="30" class="min-h-11 rounded-xl border px-3 text-base font-normal"></label>
                        <div class="hidden sm:block"></div>
                        <label class="grid gap-1 text-xs font-bold">Password (min 12)<input v-model="userCreateForm.password" type="password" required minlength="12" autocomplete="new-password" class="min-h-11 rounded-xl border px-3 text-base font-normal"></label>
                        <label class="grid gap-1 text-xs font-bold">Confirm password<input v-model="userCreateForm.password_confirmation" type="password" required minlength="12" autocomplete="new-password" class="min-h-11 rounded-xl border px-3 text-base font-normal"></label>
                        <button type="submit" :disabled="saving" class="min-h-12 rounded-xl bg-emerald-800 px-5 font-bold text-white sm:col-span-2">{{ saving ? 'Saving…' : 'Create user account' }}</button>
                    </form>

                    <section class="grid gap-4 rounded-3xl border border-stone-200 bg-white p-4 shadow-sm sm:p-5">
                        <div class="flex flex-wrap gap-2">
                            <button
                                v-for="tab in [{ key: 'all', label: 'All' }, { key: 'customer', label: 'Customers' }, { key: 'manager', label: 'Managers' }, { key: 'super_admin', label: 'Super Admins' }] as const"
                                :key="tab.key"
                                type="button"
                                class="min-h-10 rounded-full border px-4 text-xs font-bold"
                                :class="userRoleFilter === tab.key ? 'border-emerald-900 bg-emerald-900 text-white' : 'border-stone-300 bg-white text-stone-700'"
                                @click="userRoleFilter = tab.key; loadUsers(1)"
                            >{{ tab.label }}</button>
                        </div>
                        <div class="grid gap-3 sm:grid-cols-[minmax(0,1fr)_11rem]">
                            <input v-model="userSearch" type="search" placeholder="Search name, phone, ya email" class="min-h-11 rounded-xl border border-stone-300 px-4 text-sm" @input="searchUsers">
                            <select v-model="userStatusFilter" class="min-h-11 rounded-xl border border-stone-300 bg-white px-3 text-sm" @change="loadUsers(1)">
                                <option value="all">All status</option>
                                <option value="active">Active only</option>
                                <option value="inactive">Suspended only</option>
                            </select>
                        </div>

                        <div v-if="loading" class="py-10 text-center text-stone-600">Users load ho rahe hain…</div>
                        <p v-else-if="users.length === 0" class="py-8 text-center text-sm text-stone-600">Koi user nahi mila.</p>
                        <div v-else class="overflow-x-auto">
                            <table class="w-full min-w-[700px] border-collapse text-left text-sm">
                                <thead>
                                    <tr class="border-b border-stone-200 text-xs uppercase tracking-wide text-stone-500">
                                        <th class="px-3 py-3">User</th>
                                        <th class="px-3 py-3">Role</th>
                                        <th class="px-3 py-3">Nursery / Profiles</th>
                                        <th class="px-3 py-3">Status</th>
                                        <th class="px-3 py-3 text-right">Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr v-for="user in users" :key="user.id" class="border-b border-stone-100 last:border-0">
                                        <td class="px-3 py-3.5">
                                            <p class="font-bold text-stone-950">{{ user.name }}</p>
                                            <p class="text-xs text-stone-600">{{ user.phone || 'No phone' }} · {{ user.email || 'No email' }}</p>
                                        </td>
                                        <td class="px-3 py-3.5">
                                            <span class="rounded-full px-2.5 py-0.5 text-xs font-bold capitalize" :class="user.role === 'super_admin' ? 'bg-purple-100 text-purple-900' : user.role === 'manager' ? 'bg-amber-100 text-amber-900' : 'bg-emerald-100 text-emerald-900'">
                                                {{ user.role.replace('_', ' ') }}
                                            </span>
                                        </td>
                                        <td class="px-3 py-3.5 text-xs text-stone-600">
                                            <span v-if="user.role === 'manager'">{{ user.nursery?.name ?? '—' }}</span>
                                            <span v-else-if="user.role === 'customer'">{{ user.customer_profiles_count ?? 0 }} nursery profile(s)</span>
                                            <span v-else>Platform-wide</span>
                                        </td>
                                        <td class="px-3 py-3.5">
                                            <span class="rounded-full px-2.5 py-0.5 text-xs font-bold" :class="user.is_active ? 'bg-emerald-100 text-emerald-900' : 'bg-red-100 text-red-900'">
                                                {{ user.is_active ? 'Active' : 'Suspended' }}
                                            </span>
                                        </td>
                                        <td class="px-3 py-3.5 text-right">
                                            <div class="flex justify-end gap-2">
                                                <button type="button" class="rounded-lg border border-stone-300 px-3 py-1.5 text-xs font-bold" @click="inspectUser(user)">Edit / View</button>
                                                <button type="button" :disabled="saving" class="rounded-lg px-2.5 py-1.5 text-xs font-bold" :class="user.is_active ? 'text-red-700' : 'text-emerald-800'" @click="quickToggleUserActive(user)">{{ user.is_active ? 'Suspend' : 'Activate' }}</button>
                                            </div>
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>

                        <nav v-if="!loading && userLastPage > 1" class="flex items-center justify-between border-t pt-3 text-xs">
                            <span>Page {{ userPage }} of {{ userLastPage }} · {{ userTotal }} users</span>
                            <div class="flex gap-2">
                                <button type="button" :disabled="userPage <= 1" class="rounded-lg border px-3 py-1.5 font-bold" @click="loadUsers(userPage - 1)">Previous</button>
                                <button type="button" :disabled="userPage >= userLastPage" class="rounded-lg border px-3 py-1.5 font-bold" @click="loadUsers(userPage + 1)">Next</button>
                            </div>
                        </nav>
                    </section>

                    <!-- Inspect / Edit User Modal -->
                    <div v-if="inspectingUser" class="fixed inset-0 z-50 grid place-items-center bg-stone-950/50 p-4" @click.self="inspectingUser = null">
                        <div class="max-h-[90vh] w-full max-w-xl overflow-y-auto rounded-3xl bg-white p-5 shadow-2xl sm:p-6">
                            <div class="flex items-start justify-between gap-3 border-b pb-3">
                                <div>
                                    <h2 class="text-xl font-bold">{{ inspectingUser.name }}</h2>
                                    <p class="text-xs capitalize text-stone-600">{{ inspectingUser.role.replace('_', ' ') }}</p>
                                </div>
                                <button type="button" class="grid size-9 place-items-center rounded-xl border text-lg font-bold" @click="inspectingUser = null">×</button>
                            </div>
                            <form class="mt-4 grid gap-3 sm:grid-cols-2" @submit.prevent="saveInspectedUser">
                                <label class="grid gap-1 text-xs font-bold">Name<input v-model="userEditForm.name" required class="min-h-10 rounded-lg border px-3 text-sm font-normal"></label>
                                <label class="grid gap-1 text-xs font-bold">Status
                                    <select v-model="userEditForm.is_active" class="min-h-10 rounded-lg border bg-white px-3 text-sm font-normal"><option :value="true">Active</option><option :value="false">Suspended</option></select>
                                </label>
                                <label class="grid gap-1 text-xs font-bold">Phone<input v-model="userEditForm.phone" :required="inspectingUser.role === 'customer'" class="min-h-10 rounded-lg border px-3 text-sm font-normal"></label>
                                <label class="grid gap-1 text-xs font-bold">Email<input v-model="userEditForm.email" type="email" :required="inspectingUser.role !== 'customer'" class="min-h-10 rounded-lg border px-3 text-sm font-normal"></label>
                                <label v-if="inspectingUser.role === 'manager'" class="grid gap-1 text-xs font-bold sm:col-span-2">Assigned Nursery
                                    <select v-model.number="userEditForm.nursery_id" required class="min-h-10 rounded-lg border bg-white px-3 text-sm font-normal">
                                        <option v-for="nursery in userNurseryOptions" :key="nursery.id" :value="nursery.id">{{ nursery.name }}</option>
                                    </select>
                                </label>
                                <label class="grid gap-1 text-xs font-bold">Reset Password (optional)<input v-model="userEditForm.password" type="password" autocomplete="new-password" class="min-h-10 rounded-lg border px-3 text-sm font-normal"></label>
                                <label class="grid gap-1 text-xs font-bold">Confirm Password<input v-model="userEditForm.password_confirmation" type="password" autocomplete="new-password" class="min-h-10 rounded-lg border px-3 text-sm font-normal"></label>
                                <button type="submit" :disabled="saving" class="min-h-11 rounded-xl bg-emerald-800 px-4 text-sm font-bold text-white sm:col-span-2">{{ saving ? 'Saving…' : 'Save user changes' }}</button>
                            </form>

                            <div v-if="inspectingUser.role === 'customer'" class="mt-5 border-t pt-4">
                                <h3 class="text-sm font-bold">Customer Orders ({{ inspectingUserOrders.length }})</h3>
                                <p v-if="inspectingUserOrders.length === 0" class="mt-2 text-xs text-stone-600">Is customer ka abhi koi order nahi hai.</p>
                                <ul v-else class="mt-2 grid gap-2">
                                    <li v-for="order in inspectingUserOrders" :key="order.id" class="flex justify-between rounded-xl border p-2.5 text-xs">
                                        <span><b>{{ order.order_number ?? `#${order.id}` }}</b> · {{ order.nursery?.name }} · {{ order.booking_date }}</span>
                                        <span><b>₹{{ formatInr(order.total) }}</b> · {{ order.status }}</span>
                                    </li>
                                </ul>
                            </div>
                        </div>
                    </div>
                </section>

                <!-- GLOBAL ORDERS SECTION -->
                <section v-else-if="isOrdersPage" class="grid content-start gap-5">
                    <div class="flex flex-wrap items-end justify-between gap-3">
                        <div>
                            <p class="text-sm font-semibold text-emerald-800">Platform Monitor</p>
                            <h1 class="mt-1 text-3xl font-bold tracking-tight">All Orders & Returns</h1>
                            <p class="mt-1 text-sm text-stone-600">{{ ordersMonitorTab === 'orders' ? `${ordersTotal} orders across all nurseries` : `${globalReturns.length} return requests` }}</p>
                        </div>
                        <div class="flex gap-1.5 rounded-xl bg-stone-200/70 p-1">
                            <button type="button" class="min-h-10 rounded-lg px-3.5 text-xs font-bold" :class="ordersMonitorTab === 'orders' ? 'bg-white text-emerald-950 shadow-sm' : 'text-stone-700'" @click="ordersMonitorTab = 'orders'; loadGlobalOrders(1)">Orders</button>
                            <button type="button" class="min-h-10 rounded-lg px-3.5 text-xs font-bold" :class="ordersMonitorTab === 'returns' ? 'bg-white text-emerald-950 shadow-sm' : 'text-stone-700'" @click="ordersMonitorTab = 'returns'; loadGlobalReturns()">Returns & Refunds</button>
                        </div>
                    </div>

                    <section v-if="ordersMonitorTab === 'returns'" class="grid gap-3 rounded-3xl border border-stone-200 bg-white p-4 shadow-sm sm:p-5">
                        <div v-if="loading" class="py-10 text-center text-stone-600">Returns load ho rahi hain…</div>
                        <p v-else-if="globalReturns.length === 0" class="py-8 text-center text-sm text-stone-600">Abhi koi return request nahi hai.</p>
                        <ul v-else class="grid gap-3">
                            <li v-for="ret in globalReturns" :key="ret.id" class="grid gap-2 rounded-2xl border border-stone-200 p-4 text-sm">
                                <div class="flex flex-wrap items-start justify-between gap-2">
                                    <div>
                                        <p class="font-bold">{{ ret.return_number }} · Order {{ ret.booking?.order_number ?? `#${ret.booking?.id}` }}</p>
                                        <p class="text-xs text-stone-600">{{ ret.nursery?.name }} · {{ ret.customer?.name }} ({{ ret.customer?.phone }}) · <span class="capitalize">{{ ret.reason.replaceAll('_', ' ') }}</span></p>
                                    </div>
                                    <span class="rounded-full bg-amber-100 px-2.5 py-0.5 text-xs font-bold capitalize text-amber-950">{{ ret.status }}</span>
                                </div>
                                <div class="flex justify-between border-t border-stone-100 pt-2 text-xs text-stone-700">
                                    <span>Requested: <b>₹{{ formatInr(ret.requested_refund_amount) }}</b></span>
                                    <span>Refunded: <b class="text-emerald-900">₹{{ formatInr(ret.refunded_amount) }}</b></span>
                                </div>
                            </li>
                        </ul>
                    </section>

                    <section v-else class="grid gap-4 rounded-3xl border border-stone-200 bg-white p-4 shadow-sm sm:p-5">
                        <div class="grid gap-3 sm:grid-cols-[minmax(0,1fr)_10rem_10rem]">
                            <input v-model="ordersSearch" type="search" placeholder="Search ORD-..., customer, ya phone" class="min-h-11 rounded-xl border border-stone-300 px-4 text-sm" @input="searchGlobalOrders">
                            <select v-model="ordersSourceFilter" class="min-h-11 rounded-xl border border-stone-300 bg-white px-3 text-sm" @change="loadGlobalOrders(1)">
                                <option value="all">All sources</option>
                                <option value="online">Online only</option>
                                <option value="manual">Manual only</option>
                            </select>
                            <select v-model="ordersStatusFilter" class="min-h-11 rounded-xl border border-stone-300 bg-white px-3 text-sm" @change="loadGlobalOrders(1)">
                                <option value="all">All status</option>
                                <option value="new">New</option>
                                <option value="confirmed">Confirmed</option>
                                <option value="delivered">Delivered</option>
                                <option value="cancelled">Cancelled</option>
                            </select>
                        </div>

                        <div v-if="loading" class="py-10 text-center text-stone-600">Orders load ho rahe hain…</div>
                        <p v-else-if="globalOrders.length === 0" class="py-8 text-center text-sm text-stone-600">Koi order nahi mila.</p>
                        <ul v-else class="grid gap-3">
                            <li v-for="order in globalOrders" :key="order.id" class="grid gap-2 rounded-2xl border border-stone-200 p-4 text-sm">
                                <div class="flex flex-wrap items-start justify-between gap-2">
                                    <div>
                                        <p class="font-bold">{{ order.order_number ?? `#${order.id}` }} · {{ order.customer?.name }} ({{ order.customer?.phone }})</p>
                                        <p class="text-xs text-stone-600">{{ order.nursery?.name }} · {{ order.booking_date }} <span v-if="order.fulfillment_type">· {{ order.fulfillment_type }}</span></p>
                                    </div>
                                    <div class="flex gap-1.5">
                                        <span class="rounded-full px-2.5 py-0.5 text-xs font-bold capitalize" :class="order.source === 'online' ? 'bg-emerald-100 text-emerald-900' : 'bg-stone-100 text-stone-700'">{{ order.source }}</span>
                                        <span class="rounded-full bg-stone-100 px-2.5 py-0.5 text-xs font-bold capitalize">{{ order.status }}</span>
                                    </div>
                                </div>
                                <div class="flex flex-wrap justify-between border-t border-stone-100 pt-2 text-xs text-stone-700">
                                    <span>Payment: <b class="capitalize">{{ order.payment_status }}</b> ({{ order.payment_method ?? 'manual' }})</span>
                                    <span>Total <b>₹{{ formatInr(order.total) }}</b> · Paid ₹{{ formatInr(order.paid) }}</span>
                                </div>
                            </li>
                        </ul>

                        <nav v-if="!loading && ordersLastPage > 1" class="flex items-center justify-between border-t pt-3 text-xs">
                            <span>Page {{ ordersPage }} of {{ ordersLastPage }} · {{ ordersTotal }} total</span>
                            <div class="flex gap-2">
                                <button type="button" :disabled="ordersPage <= 1" class="rounded-lg border px-3 py-1.5 font-bold" @click="loadGlobalOrders(ordersPage - 1)">Previous</button>
                                <button type="button" :disabled="ordersPage >= ordersLastPage" class="rounded-lg border px-3 py-1.5 font-bold" @click="loadGlobalOrders(ordersPage + 1)">Next</button>
                            </div>
                        </nav>
                    </section>
                </section>

                <!-- VARIETIES SECTION -->
                <section v-else-if="isVarietiesPage" class="grid content-start gap-5">
                    <div class="flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
                        <div>
                            <p class="text-sm font-semibold text-emerald-800">Global master · Per nursery control</p>
                            <h1 class="mt-1 text-3xl font-bold tracking-tight">Varieties</h1>
                            <p class="mt-1 max-w-2xl text-sm leading-6 text-stone-600">Har nursery ka active status alag hai. Disable karne par us nursery ke saare variety items public page se hide honge.</p>
                        </div>
                        <a v-if="!isVarietyCreate" href="/app/admin/varieties/create" class="inline-flex min-h-12 items-center justify-center rounded-xl bg-emerald-800 px-5 font-bold text-white" @click="navigateFromLink($event, '/app/admin/varieties/create')">+ Add variety</a>
                    </div>

                    <section v-if="isVarietyCreate" class="mx-auto grid w-full max-w-xl gap-4 rounded-3xl border border-stone-200 bg-white p-5 shadow-sm sm:p-7">
                        <div><a href="/app/admin/varieties" class="text-sm font-bold text-emerald-800" @click="navigateFromLink($event, '/app/admin/varieties')">← Back to varieties</a><h2 class="mt-3 text-2xl font-bold">Add global variety</h2><p class="mt-1 text-sm text-stone-600">Sabhi nurseries ke liye fruit type aur variety name add karein.</p></div>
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
