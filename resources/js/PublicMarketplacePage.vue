<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, reactive, ref } from 'vue';
import PublicCheckoutPanel from './components/PublicCheckoutPanel.vue';
import { createCheckoutFormState, type CheckoutPreviewData, type NurseryOffers } from './checkout';
import { openRazorpayCheckout, type RazorpayCheckoutPayload } from './razorpay';

interface NurserySummary {
    id: number;
    name: string;
    slug: string;
    phone: string | null;
    address: string | null;
    online_orders_enabled: boolean;
    cod_enabled: boolean;
    pickup_enabled: boolean;
    delivery_enabled: boolean;
    delivery_fee: string;
    razorpay_enabled?: boolean;
    offers?: NurseryOffers;
    live_items_count?: number;
}

interface MarketplaceItem {
    id: number;
    image_url: string | null;
    variety: { id: number; fruit_type: string; name: string };
    nursery: NurserySummary;
    type: 'plant' | 'budwood';
    age_label: string | null;
    unit: 'plant' | 'stick';
    price: string;
    available_stock: number;
    pieces_per_bundle: number | null;
    bundle_price: string | null;
    available_months: number[] | null;
    comparison: { sellers_count: number; min_price: string };
}

interface CartItemEntry {
    id: number;
    nursery_item_id: number;
    quantity: number;
    available_stock: number;
    is_available: boolean;
    unit_price: string;
    line_total: string;
    variety_name: string;
    fruit_type: string;
    type: 'plant' | 'budwood';
    age_label: string | null;
    unit: 'plant' | 'stick';
    image_url: string | null;
}

interface CartState {
    items: CartItemEntry[];
    items_count: number;
    subtotal: string;
    delivery_fee: string;
    has_unavailable_items: boolean;
    store: NurserySummary;
}

interface CustomerAccount {
    id: number;
    name: string;
    phone: string | null;
    email: string | null;
    default_address?: string | null;
    role: 'super_admin' | 'manager' | 'customer';
}

interface PlacedOrder {
    id: number;
    order_number: string | null;
    booking_date?: string;
    status: string;
    fulfillment_type: 'pickup' | 'delivery' | null;
    delivery_fee: string;
    discount_amount?: string;
    discount_type?: 'welcome' | 'coupon' | null;
    coupon_code?: string | null;
    shipping_address: string | null;
    payment_method: string | null;
    payment_status: string;
    total: string;
    nursery?: { id: number; name: string; slug: string; phone: string | null };
    lines?: { id: number; item_description: string; quantity: number; rate: string; line_total: string }[];
}

interface MarketplaceResponse {
    data: {
        items: MarketplaceItem[];
        nurseries: NurserySummary[];
        filters: { type_counts: { plant: number; budwood: number }; fruit_types: string[] };
    };
    meta: { current_page: number; last_page: number; total: number };
}

const ACTIVE_CART_STORAGE_KEY = 'ns_active_cart_nursery';

const items = ref<MarketplaceItem[]>([]);
const nurseries = ref<NurserySummary[]>([]);
const typeCounts = ref({ plant: 0, budwood: 0 });
const fruitTypes = ref<string[]>([]);
const currentPage = ref(1);
const lastPage = ref(1);
const totalItems = ref(0);

const selectedType = ref<'all' | 'plant' | 'budwood'>('all');
const selectedFruit = ref('all');
const selectedNurseryId = ref<number>(0);
const selectedFulfillment = ref<'all' | 'delivery' | 'pickup'>('all');
const selectedSort = ref<'price_asc' | 'price_desc' | 'latest'>('price_asc');
const searchText = ref('');

const loading = ref(true);
const errorMessage = ref('');
const brokenImageIds = ref<Set<number>>(new Set());
const lightboxItem = ref<MarketplaceItem | null>(null);

// Compare sellers modal
const compareVariety = ref<{ id: number; fruit_type: string; name: string } | null>(null);
const compareOffers = ref<MarketplaceItem[]>([]);
const compareLoading = ref(false);

// Cart + Auth + Checkout state
const activeCartNursery = ref<{ slug: string; name: string } | null>(readStoredCartNursery());
const cart = ref<CartState | null>(null);
const cartOpen = ref(false);
const drawerView = ref<'cart' | 'auth' | 'checkout' | 'success' | 'orders'>('cart');
const authMode = ref<'login' | 'register'>('login');
const pendingAuthAction = ref<'checkout' | 'orders' | null>(null);
const sessionUser = ref<CustomerAccount | null>(null);
const myOrders = ref<PlacedOrder[]>([]);
const ordersLoading = ref(false);
const cartBusy = ref(false);
const cartError = ref('');
const cartNotice = ref('');
const placedOrder = ref<PlacedOrder | null>(null);
const switchNurseryCandidate = ref<MarketplaceItem | null>(null);

const loginForm = reactive({ login: '', password: '' });
const registerForm = reactive({ name: '', phone: '', email: '', password: '', password_confirmation: '' });
const checkoutForm = reactive(createCheckoutFormState());
const checkoutPreview = ref<CheckoutPreviewData | null>(null);
const previewLoading = ref(false);

let searchTimer: ReturnType<typeof setTimeout> | undefined;
let latestRequest = 0;

const customerUser = computed(() => sessionUser.value?.role === 'customer' ? sessionUser.value : null);
const activeStore = computed(() => cart.value?.store ?? nurseries.value.find((entry) => entry.slug === activeCartNursery.value?.slug) ?? null);
const checkoutDeliveryFee = computed(() => {
    if (checkoutPreview.value) return Number(checkoutPreview.value.delivery_fee);
    if (checkoutForm.fulfillment_type !== 'delivery') return 0;
    return Number(activeStore.value?.delivery_fee ?? 0);
});
const checkoutTotal = computed(() => {
    if (checkoutPreview.value) return Number(checkoutPreview.value.total);
    return Number(cart.value?.subtotal ?? 0) + checkoutDeliveryFee.value;
});

const fruitEmojis: Record<string, string> = {
    apple: '🍎', apricot: '🍑', cherry: '🍒', kiwi: '🥝', lemon: '🍋',
    mango: '🥭', orange: '🍊', peach: '🍑', pear: '🍐', persimmon: '🍊', plum: '🫐',
};

function fruitEmoji(fruitType: string): string {
    return fruitEmojis[fruitType.toLowerCase()] ?? '🌿';
}

function formatInr(amount: string | number): string {
    return new Intl.NumberFormat('en-IN', { maximumFractionDigits: 2 }).format(Number(amount));
}

function readStoredCartNursery(): { slug: string; name: string } | null {
    try {
        const raw = localStorage.getItem(ACTIVE_CART_STORAGE_KEY);
        if (!raw) return null;
        const parsed = JSON.parse(raw) as { slug?: string; name?: string };
        return parsed.slug && parsed.name ? { slug: parsed.slug, name: parsed.name } : null;
    } catch {
        return null;
    }
}

function setStoredCartNursery(nursery: { slug: string; name: string } | null): void {
    activeCartNursery.value = nursery;
    try {
        if (nursery) localStorage.setItem(ACTIVE_CART_STORAGE_KEY, JSON.stringify(nursery));
        else localStorage.removeItem(ACTIVE_CART_STORAGE_KEY);
    } catch {
        // Ignore storage errors.
    }
}

function csrfToken(): string {
    const entry = document.cookie.split('; ').find((cookie) => cookie.startsWith('XSRF-TOKEN='));
    return entry ? decodeURIComponent(entry.slice('XSRF-TOKEN='.length)) : '';
}

async function apiRequest<T>(url: string, options: RequestInit = {}): Promise<T> {
    const headers = new Headers(options.headers);
    headers.set('Accept', 'application/json');
    const method = (options.method ?? 'GET').toUpperCase();

    if (['POST', 'PUT', 'PATCH', 'DELETE'].includes(method)) {
        const token = csrfToken();
        if (token) headers.set('X-XSRF-TOKEN', token);
        if (options.body) headers.set('Content-Type', 'application/json');
    }

    const response = await fetch(url, { ...options, headers, credentials: 'same-origin' });
    const payload = await response.json().catch(() => null);

    if (!response.ok) {
        const validationMessage = payload?.errors ? Object.values(payload.errors as Record<string, string[]>).flat()[0] : null;
        throw new Error(validationMessage || payload?.message || 'Request failed. Please try again.');
    }

    return payload as T;
}

function showCartNotice(message: string): void {
    cartNotice.value = message;
    window.setTimeout(() => {
        if (cartNotice.value === message) cartNotice.value = '';
    }, 3200);
}

function canOrderFromNursery(nursery: NurserySummary): boolean {
    return Boolean(
        nursery.online_orders_enabled
        && (nursery.cod_enabled || nursery.razorpay_enabled)
        && (nursery.pickup_enabled || nursery.delivery_enabled),
    );
}

function hasWorkingImage(item: MarketplaceItem): boolean {
    return item.image_url !== null && !brokenImageIds.value.has(item.id);
}

function markImageBroken(item: MarketplaceItem): void {
    brokenImageIds.value = new Set([...brokenImageIds.value, item.id]);
}

async function loadMarketplace(page = 1): Promise<void> {
    const requestId = ++latestRequest;
    loading.value = true;
    errorMessage.value = '';

    try {
        const query = new URLSearchParams({
            page: String(page),
            per_page: '12',
            sort: selectedSort.value,
        });
        if (selectedType.value !== 'all') query.set('type', selectedType.value);
        if (selectedFruit.value !== 'all') query.set('fruit_type', selectedFruit.value);
        if (selectedNurseryId.value > 0) query.set('nursery_id', String(selectedNurseryId.value));
        if (selectedFulfillment.value !== 'all') query.set('fulfillment', selectedFulfillment.value);
        if (searchText.value.trim()) query.set('search', searchText.value.trim());

        const response = await apiRequest<MarketplaceResponse>(`/api/public/marketplace?${query.toString()}`);
        if (requestId !== latestRequest) return;

        brokenImageIds.value = new Set();
        items.value = response.data.items;
        nurseries.value = response.data.nurseries;
        typeCounts.value = response.data.filters.type_counts;
        fruitTypes.value = response.data.filters.fruit_types;
        currentPage.value = response.meta.current_page;
        lastPage.value = response.meta.last_page;
        totalItems.value = response.meta.total;
    } catch (error) {
        if (requestId === latestRequest) {
            errorMessage.value = error instanceof Error ? error.message : 'Could not load products.';
        }
    } finally {
        if (requestId === latestRequest) loading.value = false;
    }
}

function searchProducts(): void {
    clearTimeout(searchTimer);
    searchTimer = setTimeout(() => {
        void loadMarketplace(1);
    }, 300);
}

function filterByNursery(nurseryId: number): void {
    selectedNurseryId.value = selectedNurseryId.value === nurseryId ? 0 : nurseryId;
    void loadMarketplace(1);
}

function clearFilters(): void {
    selectedType.value = 'all';
    selectedFruit.value = 'all';
    selectedNurseryId.value = 0;
    selectedFulfillment.value = 'all';
    selectedSort.value = 'price_asc';
    searchText.value = '';
    void loadMarketplace(1);
}

async function openCompareModal(item: MarketplaceItem): Promise<void> {
    compareVariety.value = item.variety;
    compareOffers.value = [];
    compareLoading.value = true;
    try {
        const response = await apiRequest<{ data: { offers: MarketplaceItem[] } }>(
            `/api/public/varieties/${item.variety.id}/offers?type=${encodeURIComponent(item.type)}`,
        );
        compareOffers.value = response.data.offers;
    } catch {
        compareOffers.value = [item];
    } finally {
        compareLoading.value = false;
    }
}

function closeCompareModal(): void {
    compareVariety.value = null;
    compareOffers.value = [];
}

async function loadSession(): Promise<void> {
    try {
        const response = await apiRequest<{ data: CustomerAccount }>('/api/me');
        sessionUser.value = response.data;
        if (response.data.role === 'customer') {
            if (!checkoutForm.customer_name.trim()) checkoutForm.customer_name = response.data.name;
            if (!checkoutForm.customer_phone.trim() && response.data.phone) checkoutForm.customer_phone = response.data.phone;
            if (!checkoutForm.shipping_address.trim() && response.data.default_address) checkoutForm.shipping_address = response.data.default_address;
        }
    } catch {
        sessionUser.value = null;
    }
}

async function loadActiveCart(): Promise<void> {
    if (!activeCartNursery.value) {
        cart.value = null;
        return;
    }

    try {
        const response = await apiRequest<{ data: CartState }>(`/api/public/nurseries/${encodeURIComponent(activeCartNursery.value.slug)}/cart`);
        cart.value = response.data;
        if (response.data.items_count === 0) {
            setStoredCartNursery(null);
        }
    } catch {
        cart.value = null;
        setStoredCartNursery(null);
    }
}

function activeCartItemFor(item: MarketplaceItem): CartItemEntry | undefined {
    if (activeCartNursery.value?.slug !== item.nursery.slug) return undefined;
    return cart.value?.items.find((entry) => entry.nursery_item_id === item.id);
}

async function addToCart(item: MarketplaceItem, forceReplace = false): Promise<void> {
    if (
        !forceReplace
        && activeCartNursery.value
        && activeCartNursery.value.slug !== item.nursery.slug
        && (cart.value?.items_count ?? 0) > 0
    ) {
        switchNurseryCandidate.value = item;
        return;
    }

    cartBusy.value = true;
    cartError.value = '';
    try {
        if (forceReplace && activeCartNursery.value && activeCartNursery.value.slug !== item.nursery.slug) {
            await apiRequest(`/api/public/nurseries/${encodeURIComponent(activeCartNursery.value.slug)}/cart`, { method: 'DELETE' }).catch(() => null);
        }

        const response = await apiRequest<{ data: CartState }>(
            `/api/public/nurseries/${encodeURIComponent(item.nursery.slug)}/cart/items`,
            { method: 'POST', body: JSON.stringify({ nursery_item_id: item.id, quantity: 1 }) },
        );
        setStoredCartNursery({ slug: item.nursery.slug, name: item.nursery.name });
        cart.value = response.data;
        switchNurseryCandidate.value = null;
        closeCompareModal();
        showCartNotice(`Added ${item.variety.name} (${item.nursery.name}) to cart.`);
    } catch (error) {
        cartError.value = error instanceof Error ? error.message : 'Could not add item to cart.';
        openCartDrawer('cart');
    } finally {
        cartBusy.value = false;
    }
}

async function updateCartQuantity(cartItem: CartItemEntry, quantity: number): Promise<void> {
    if (!activeCartNursery.value) return;
    cartBusy.value = true;
    cartError.value = '';
    try {
        const response = await apiRequest<{ data: CartState }>(
            `/api/public/nurseries/${encodeURIComponent(activeCartNursery.value.slug)}/cart/items/${cartItem.id}`,
            { method: 'PATCH', body: JSON.stringify({ quantity: Math.max(0, quantity) }) },
        );
        cart.value = response.data;
        if (response.data.items_count === 0) setStoredCartNursery(null);
    } catch (error) {
        cartError.value = error instanceof Error ? error.message : 'Could not update quantity.';
    } finally {
        cartBusy.value = false;
    }
}

async function removeCartItem(cartItem: CartItemEntry): Promise<void> {
    if (!activeCartNursery.value) return;
    cartBusy.value = true;
    cartError.value = '';
    try {
        const response = await apiRequest<{ data: CartState }>(
            `/api/public/nurseries/${encodeURIComponent(activeCartNursery.value.slug)}/cart/items/${cartItem.id}`,
            { method: 'DELETE' },
        );
        cart.value = response.data;
        if (response.data.items_count === 0) setStoredCartNursery(null);
    } catch (error) {
        cartError.value = error instanceof Error ? error.message : 'Could not remove item.';
    } finally {
        cartBusy.value = false;
    }
}

function syncDefaultFulfillmentType(): void {
    const store = activeStore.value;
    if (!store) return;
    if (checkoutForm.fulfillment_type === 'pickup' && !store.pickup_enabled && store.delivery_enabled) {
        checkoutForm.fulfillment_type = 'delivery';
    } else if (checkoutForm.fulfillment_type === 'delivery' && !store.delivery_enabled && store.pickup_enabled) {
        checkoutForm.fulfillment_type = 'pickup';
    }
    if (checkoutForm.payment_method === 'razorpay' && !store.razorpay_enabled && store.cod_enabled) {
        checkoutForm.payment_method = 'cod';
    } else if (checkoutForm.payment_method === 'cod' && !store.cod_enabled && store.razorpay_enabled) {
        checkoutForm.payment_method = 'razorpay';
    }
}

async function loadMyOrders(): Promise<void> {
    if (!customerUser.value) return;
    ordersLoading.value = true;
    cartError.value = '';
    try {
        const response = await apiRequest<{ data: PlacedOrder[] }>('/api/customer/orders');
        myOrders.value = response.data;
    } catch (error) {
        cartError.value = error instanceof Error ? error.message : 'Could not load orders.';
    } finally {
        ordersLoading.value = false;
    }
}

async function loginCustomer(): Promise<void> {
    cartBusy.value = true;
    cartError.value = '';
    try {
        await fetch('/sanctum/csrf-cookie', { credentials: 'same-origin' });
        const response = await apiRequest<{ data: CustomerAccount }>('/api/customer/login', {
            method: 'POST',
            body: JSON.stringify(loginForm),
        });
        sessionUser.value = response.data;
        if (!checkoutForm.customer_name.trim()) checkoutForm.customer_name = response.data.name;
        if (!checkoutForm.customer_phone.trim() && response.data.phone) checkoutForm.customer_phone = response.data.phone;
        loginForm.password = '';
        await loadActiveCart();
        await continueAfterAuth();
    } catch (error) {
        cartError.value = error instanceof Error ? error.message : 'Sign in failed.';
    } finally {
        cartBusy.value = false;
    }
}

async function registerCustomer(): Promise<void> {
    cartBusy.value = true;
    cartError.value = '';
    try {
        await fetch('/sanctum/csrf-cookie', { credentials: 'same-origin' });
        const response = await apiRequest<{ data: CustomerAccount }>('/api/customer/register', {
            method: 'POST',
            body: JSON.stringify(registerForm),
        });
        sessionUser.value = response.data;
        if (!checkoutForm.customer_name.trim()) checkoutForm.customer_name = response.data.name;
        if (!checkoutForm.customer_phone.trim() && response.data.phone) checkoutForm.customer_phone = response.data.phone;
        registerForm.password = '';
        registerForm.password_confirmation = '';
        await loadActiveCart();
        await continueAfterAuth();
    } catch (error) {
        cartError.value = error instanceof Error ? error.message : 'Could not create account.';
    } finally {
        cartBusy.value = false;
    }
}

async function logoutCustomer(): Promise<void> {
    cartBusy.value = true;
    try {
        await apiRequest('/api/logout', { method: 'POST' });
        sessionUser.value = null;
        myOrders.value = [];
        await loadActiveCart();
        if (drawerView.value === 'checkout' || drawerView.value === 'orders') drawerView.value = 'cart';
        showCartNotice('Signed out.');
    } finally {
        cartBusy.value = false;
    }
}

async function loadCheckoutPreview(couponCode?: string): Promise<void> {
    if (!activeCartNursery.value) return;
    if (typeof couponCode === 'string') {
        checkoutForm.coupon_code = couponCode;
    }
    previewLoading.value = true;
    try {
        const response = await apiRequest<{ data: CheckoutPreviewData }>(
            `/api/public/nurseries/${encodeURIComponent(activeCartNursery.value.slug)}/checkout/preview`,
            {
                method: 'POST',
                body: JSON.stringify({
                    fulfillment_type: checkoutForm.fulfillment_type,
                    coupon_code: checkoutForm.coupon_code || null,
                    create_account: !customerUser.value && checkoutForm.create_account,
                }),
            },
        );
        checkoutPreview.value = response.data;
    } catch {
        // Keep subtotal fallback on transient error.
    } finally {
        previewLoading.value = false;
    }
}

function openAuthFromCheckout(mode: 'login' | 'register' = 'login'): void {
    pendingAuthAction.value = 'checkout';
    authMode.value = mode;
    drawerView.value = 'auth';
    if (mode === 'register') {
        if (!registerForm.name.trim() && checkoutForm.customer_name.trim()) registerForm.name = checkoutForm.customer_name;
        if (!registerForm.phone.trim() && checkoutForm.customer_phone.trim()) registerForm.phone = checkoutForm.customer_phone;
        if (!registerForm.email.trim() && checkoutForm.customer_email.trim()) registerForm.email = checkoutForm.customer_email;
    }
}

function openPostOrderRegistration(): void {
    pendingAuthAction.value = 'orders';
    authMode.value = 'register';
    drawerView.value = 'auth';
    if (!registerForm.name.trim() && checkoutForm.customer_name.trim()) registerForm.name = checkoutForm.customer_name;
    if (!registerForm.phone.trim() && checkoutForm.customer_phone.trim()) registerForm.phone = checkoutForm.customer_phone;
    if (!registerForm.email.trim() && checkoutForm.customer_email.trim()) registerForm.email = checkoutForm.customer_email;
}

async function continueAfterAuth(): Promise<void> {
    const nextAction = pendingAuthAction.value;
    pendingAuthAction.value = null;

    if (nextAction === 'checkout') {
        syncDefaultFulfillmentType();
        checkoutForm.create_account = false;
        checkoutForm.password = '';
        checkoutForm.password_confirmation = '';
        drawerView.value = 'checkout';
        void loadCheckoutPreview();
        return;
    }

    if (nextAction === 'orders') {
        drawerView.value = 'orders';
        await loadMyOrders();
        return;
    }

    closeCartDrawer();
    showCartNotice(`Welcome, ${customerUser.value?.name ?? ''}!`);
}

function openCartDrawer(view: 'cart' | 'auth' | 'checkout' | 'success' | 'orders' = 'cart'): void {
    syncDefaultFulfillmentType();
    cartError.value = '';
    if (view === 'orders' && !customerUser.value) {
        pendingAuthAction.value = 'orders';
        authMode.value = 'login';
        drawerView.value = 'auth';
    } else {
        drawerView.value = view;
        if (view === 'checkout') void loadCheckoutPreview();
        else if (view === 'orders') void loadMyOrders();
    }
    cartOpen.value = true;
    document.body.style.overflow = 'hidden';
}

function closeCartDrawer(): void {
    cartOpen.value = false;
    document.body.style.overflow = '';
}

async function verifyAndConfirmMarketplaceRazorpay(nurserySlug: string, bookingId: number, razorpayPayload: RazorpayCheckoutPayload): Promise<void> {
    const paymentResponse = await openRazorpayCheckout(razorpayPayload);
    const verified = await apiRequest<{ data: PlacedOrder }>(
        `/api/public/nurseries/${encodeURIComponent(nurserySlug)}/payments/razorpay/verify`,
        {
            method: 'POST',
            body: JSON.stringify({
                booking_id: bookingId,
                ...paymentResponse,
            }),
        },
    );
    placedOrder.value = verified.data;
}

async function retryPlacedOrderPayment(): Promise<void> {
    if (!placedOrder.value) return;
    const slug = placedOrder.value.nursery?.slug ?? activeCartNursery.value?.slug;
    if (!slug) return;
    cartBusy.value = true;
    cartError.value = '';
    try {
        const response = await apiRequest<{ data: PlacedOrder; razorpay: RazorpayCheckoutPayload }>(
            `/api/public/nurseries/${encodeURIComponent(slug)}/orders/${placedOrder.value.id}/razorpay/retry`,
            { method: 'POST' },
        );
        await verifyAndConfirmMarketplaceRazorpay(slug, response.data.id, response.razorpay);
    } catch (error) {
        cartError.value = error instanceof Error ? error.message : 'Payment verification failed.';
    } finally {
        cartBusy.value = false;
    }
}

async function submitCheckout(): Promise<void> {
    if (!activeCartNursery.value) return;
    const nurserySlug = activeCartNursery.value.slug;
    cartBusy.value = true;
    cartError.value = '';
    try {
        const payload = await apiRequest<{ data: PlacedOrder; user?: CustomerAccount; razorpay?: RazorpayCheckoutPayload }>(
            `/api/public/nurseries/${encodeURIComponent(nurserySlug)}/checkout`,
            {
                method: 'POST',
                body: JSON.stringify({
                    customer_name: checkoutForm.customer_name,
                    customer_phone: checkoutForm.customer_phone,
                    customer_email: checkoutForm.customer_email || null,
                    fulfillment_type: checkoutForm.fulfillment_type,
                    shipping_address: checkoutForm.fulfillment_type === 'delivery' ? checkoutForm.shipping_address : null,
                    expected_delivery_date: checkoutForm.expected_delivery_date || null,
                    requirement_notes: checkoutForm.requirement_notes || null,
                    payment_method: checkoutForm.payment_method,
                    coupon_code: checkoutForm.coupon_code || null,
                    create_account: !customerUser.value && checkoutForm.create_account,
                    password: !customerUser.value && checkoutForm.create_account ? checkoutForm.password : null,
                    password_confirmation: !customerUser.value && checkoutForm.create_account ? checkoutForm.password_confirmation : null,
                }),
            },
        );
        if (payload.user) {
            sessionUser.value = payload.user;
        }
        placedOrder.value = { ...payload.data, nursery: payload.data.nursery ?? { id: 0, name: activeCartNursery.value.name, slug: nurserySlug, phone: null } };
        drawerView.value = 'success';
        checkoutPreview.value = null;
        setStoredCartNursery(null);
        cart.value = null;
        checkoutForm.requirement_notes = '';
        checkoutForm.expected_delivery_date = '';
        checkoutForm.coupon_code = '';
        checkoutForm.create_account = false;
        checkoutForm.password = '';
        checkoutForm.password_confirmation = '';
        await loadMarketplace(currentPage.value);

        if (payload.razorpay) {
            try {
                await verifyAndConfirmMarketplaceRazorpay(nurserySlug, payload.data.id, payload.razorpay);
            } catch (paymentError) {
                cartError.value = paymentError instanceof Error ? paymentError.message : 'Payment was not completed. Please retry.';
            }
        }
    } catch (error) {
        cartError.value = error instanceof Error ? error.message : 'Could not place order. Please try again.';
    } finally {
        cartBusy.value = false;
    }
}

onMounted(() => {
    void Promise.all([
        loadMarketplace(1),
        loadSession().then(() => loadActiveCart()),
    ]);
});

onBeforeUnmount(() => {
    if (searchTimer) clearTimeout(searchTimer);
    closeCartDrawer();
});
</script>

<template>
    <main class="mx-auto flex min-h-screen w-full max-w-7xl flex-col px-4 pb-24 pt-4 sm:px-6 sm:pb-12 sm:pt-6 lg:px-8">
        <!-- Top Header -->
        <header class="sticky top-0 z-40 flex flex-wrap items-center justify-between gap-3 border-b border-stone-200 bg-stone-50/90 pb-4 pt-2 backdrop-blur">
            <a href="/" class="flex min-h-11 items-center gap-3">
                <span class="grid size-11 shrink-0 place-items-center rounded-2xl bg-emerald-800 text-xl text-white" aria-hidden="true">✿</span>
                <span>
                    <span class="block text-base font-extrabold tracking-tight text-emerald-950">Nursery Saathi</span>
                    <span class="block text-xs text-stone-600">Compare nursery rates · Order online</span>
                </span>
            </a>

            <div class="flex flex-wrap items-center gap-2">
                <a
                    v-if="sessionUser && sessionUser.role !== 'customer'"
                    href="/app"
                    class="inline-flex min-h-11 items-center rounded-xl border border-emerald-800 bg-emerald-50 px-3.5 text-xs font-bold text-emerald-950 sm:text-sm"
                >Open Dashboard →</a>
                <a
                    v-else
                    href="/login"
                    class="hidden min-h-11 items-center rounded-xl px-3 text-xs font-bold text-stone-600 hover:text-stone-950 sm:inline-flex"
                >Nursery Login</a>

                <template v-if="customerUser">
                    <a
                        href="/account"
                        class="inline-flex min-h-11 items-center gap-1.5 rounded-xl border border-emerald-800 bg-emerald-50 px-3 text-sm font-bold text-emerald-950"
                    >
                        <span aria-hidden="true">👤</span>
                        <span class="hidden sm:inline">{{ customerUser.name }}</span>
                        <span class="sm:hidden">Profile</span>
                    </a>
                    <button
                        type="button"
                        class="inline-flex min-h-11 items-center gap-1.5 rounded-xl border border-stone-300 bg-white px-3 text-sm font-bold text-stone-800"
                        @click="openCartDrawer('orders')"
                    >
                        <span aria-hidden="true">📦</span>
                        <span class="hidden sm:inline">My Orders</span>
                    </button>
                </template>
                <button
                    v-else
                    type="button"
                    class="inline-flex min-h-11 items-center rounded-xl border border-stone-300 bg-white px-3.5 text-sm font-bold text-stone-800"
                    @click="openCartDrawer('auth')"
                >Sign in</button>

                <button
                    v-if="(cart?.items_count ?? 0) > 0"
                    type="button"
                    class="inline-flex min-h-11 items-center gap-2 rounded-xl bg-emerald-800 px-3.5 text-sm font-bold text-white shadow-sm"
                    @click="openCartDrawer('cart')"
                >
                    <span aria-hidden="true">🛒</span>
                    <span>Cart</span>
                    <span class="rounded-full bg-white px-2 py-0.5 text-xs font-extrabold text-emerald-950">{{ cart?.items_count }}</span>
                </button>
            </div>
        </header>

        <div v-if="cartNotice" class="fixed right-4 top-20 z-40 rounded-xl bg-emerald-900 px-4 py-3 text-sm font-bold text-white shadow-lg" role="status">{{ cartNotice }}</div>

        <section class="grid gap-6 py-5 sm:gap-8 sm:py-7">
            <!-- Hero + Search -->
            <section class="relative overflow-hidden rounded-[2rem] bg-emerald-950 px-5 py-7 text-white sm:px-8 sm:py-9">
                <div class="pointer-events-none absolute -right-12 -top-16 size-64 rounded-full border-[28px] border-emerald-800/40" aria-hidden="true"></div>
                <div class="relative grid gap-4 lg:max-w-3xl">
                    <p class="text-xs font-bold uppercase tracking-[0.18em] text-emerald-200">Verified Fruit Nurseries Marketplace</p>
                    <h1 class="text-2xl font-extrabold tracking-tight sm:text-4xl">Right variety, best rate — buy directly from verified nurseries</h1>
                    <p class="text-sm leading-6 text-emerald-100 sm:text-base">Compare plant and budwood prices across all registered nurseries and order online from the nursery you choose.</p>

                    <div class="relative mt-1">
                        <span class="pointer-events-none absolute left-4 top-1/2 -translate-y-1/2 text-lg text-stone-500" aria-hidden="true">⌕</span>
                        <input
                            v-model="searchText"
                            type="search"
                            placeholder="Search variety, fruit type, or nursery (e.g. Super Chief, Fuji, Shimla)"
                            class="min-h-13 w-full rounded-2xl bg-white pl-11 pr-4 text-base text-stone-900 outline-none placeholder:text-stone-500 focus:ring-2 focus:ring-emerald-300"
                            @input="searchProducts"
                        >
                    </div>

                    <div class="flex flex-wrap gap-2 text-xs font-semibold text-emerald-100">
                        <span class="rounded-full bg-white/10 px-3 py-1.5">{{ nurseries.length }} registered nurseries</span>
                        <span class="rounded-full bg-white/10 px-3 py-1.5">{{ typeCounts.plant }} plants · {{ typeCounts.budwood }} budwood</span>
                        <span class="rounded-full bg-white/10 px-3 py-1.5">Side-by-side rate comparison</span>
                    </div>
                </div>
            </section>

            <!-- Registered Nurseries Strip -->
            <section v-if="nurseries.length > 0" class="grid gap-3">
                <div class="flex items-end justify-between gap-3">
                    <div>
                        <h2 class="text-lg font-extrabold text-stone-950 sm:text-xl">Registered Nurseries</h2>
                        <p class="text-xs text-stone-600">Click any nursery to filter its catalogue or visit its storefront.</p>
                    </div>
                    <button
                        v-if="selectedNurseryId > 0"
                        type="button"
                        class="text-xs font-bold text-emerald-800 underline"
                        @click="selectedNurseryId = 0; loadMarketplace(1)"
                    >Show all nurseries</button>
                </div>

                <div class="flex gap-3 overflow-x-auto pb-2">
                    <article
                        v-for="nursery in nurseries"
                        :key="nursery.id"
                        class="flex w-68 shrink-0 flex-col justify-between gap-3 rounded-2xl border p-4 transition"
                        :class="selectedNurseryId === nursery.id ? 'border-emerald-800 bg-emerald-50/60 shadow-sm' : 'border-stone-200 bg-white'"
                    >
                        <div class="grid gap-1">
                            <div class="flex items-start justify-between gap-2">
                                <h3 class="font-bold text-stone-950">{{ nursery.name }}</h3>
                                <span class="shrink-0 rounded-full bg-emerald-100 px-2 py-0.5 text-[11px] font-bold text-emerald-900">{{ nursery.live_items_count ?? 0 }} items</span>
                            </div>
                            <p v-if="nursery.address" class="line-clamp-2 text-xs text-stone-600">{{ nursery.address }}</p>
                            <p class="mt-1 text-[11px] font-semibold text-stone-500">
                                {{ nursery.pickup_enabled ? 'Self-Pickup' : '' }}{{ nursery.pickup_enabled && nursery.delivery_enabled ? ' · ' : '' }}{{ nursery.delivery_enabled ? (Number(nursery.delivery_fee) > 0 ? `Delivery ₹${formatInr(nursery.delivery_fee)}` : 'Free Delivery') : '' }}
                            </p>
                            <p
                                v-if="nursery.offers?.welcome_discount?.enabled && nursery.offers?.welcome_discount?.label"
                                class="mt-1 inline-flex w-fit rounded-full bg-amber-100 px-2 py-0.5 text-[10px] font-bold text-amber-900"
                            >🎁 {{ nursery.offers.welcome_discount.label }}</p>
                        </div>
                        <div class="flex gap-2">
                            <button
                                type="button"
                                class="min-h-9 flex-1 rounded-xl border px-3 text-xs font-bold transition"
                                :class="selectedNurseryId === nursery.id ? 'border-emerald-800 bg-emerald-800 text-white' : 'border-stone-300 text-stone-800 hover:bg-stone-50'"
                                @click="filterByNursery(nursery.id)"
                            >{{ selectedNurseryId === nursery.id ? 'Filtered ✓' : 'Filter items' }}</button>
                            <a
                                :href="`/n/${nursery.slug}`"
                                class="inline-flex min-h-9 items-center justify-center rounded-xl bg-stone-100 px-3 text-xs font-bold text-stone-800 hover:bg-stone-200"
                            >Store ↗</a>
                        </div>
                    </article>
                </div>
            </section>

            <!-- Filters & Sort -->
            <section class="grid gap-3 rounded-2xl border border-stone-200 bg-white p-4 shadow-sm">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <div class="flex gap-1.5 rounded-xl bg-stone-100 p-1">
                        <button
                            v-for="tab in [{ key: 'all', label: 'All' }, { key: 'plant', label: `Plants (${typeCounts.plant})` }, { key: 'budwood', label: `Budwood (${typeCounts.budwood})` }] as const"
                            :key="tab.key"
                            type="button"
                            class="min-h-10 rounded-lg px-3.5 text-xs font-bold transition sm:text-sm"
                            :class="selectedType === tab.key ? 'bg-white text-emerald-950 shadow-sm' : 'text-stone-600'"
                            @click="selectedType = tab.key; loadMarketplace(1)"
                        >{{ tab.label }}</button>
                    </div>

                    <div class="flex flex-wrap items-center gap-2">
                        <select v-model="selectedFulfillment" class="min-h-10 rounded-xl border border-stone-300 bg-white px-3 text-xs font-semibold sm:text-sm" @change="loadMarketplace(1)">
                            <option value="all">Pickup & Delivery</option>
                            <option value="delivery">Home Delivery only</option>
                            <option value="pickup">Self-Pickup only</option>
                        </select>
                        <select v-model="selectedSort" class="min-h-10 rounded-xl border border-stone-300 bg-white px-3 text-xs font-semibold sm:text-sm" @change="loadMarketplace(1)">
                            <option value="price_asc">Rate: Low to High</option>
                            <option value="price_desc">Rate: High to Low</option>
                            <option value="latest">Newest added</option>
                        </select>
                    </div>
                </div>

                <div class="flex gap-2 overflow-x-auto pb-1">
                    <button
                        type="button"
                        class="min-h-9 shrink-0 rounded-full border px-4 text-xs font-bold sm:text-sm"
                        :class="selectedFruit === 'all' ? 'border-emerald-900 bg-emerald-900 text-white' : 'border-stone-300 bg-white text-stone-700'"
                        @click="selectedFruit = 'all'; loadMarketplace(1)"
                    >All fruits</button>
                    <button
                        v-for="fruitType in fruitTypes"
                        :key="fruitType"
                        type="button"
                        class="min-h-9 shrink-0 rounded-full border px-4 text-xs font-semibold capitalize sm:text-sm"
                        :class="selectedFruit === fruitType ? 'border-emerald-900 bg-emerald-900 text-white' : 'border-stone-300 bg-white text-stone-700'"
                        @click="selectedFruit = fruitType; loadMarketplace(1)"
                    >{{ fruitEmoji(fruitType) }} {{ fruitType }}</button>
                </div>
            </section>

            <!-- Product Grid -->
            <div v-if="loading" class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3" role="status">
                <div v-for="skeleton in 6" :key="skeleton" class="overflow-hidden rounded-2xl border border-stone-200 bg-white">
                    <div class="aspect-[4/3] animate-pulse bg-emerald-50"></div>
                    <div class="grid gap-3 p-4">
                        <div class="h-4 w-2/3 animate-pulse rounded bg-stone-100"></div>
                        <div class="h-10 animate-pulse rounded-xl bg-stone-100"></div>
                    </div>
                </div>
            </div>

            <div v-else-if="errorMessage" class="grid gap-3 rounded-2xl border border-red-200 bg-red-50 p-6 text-center" role="alert">
                <p class="text-sm text-red-900">{{ errorMessage }}</p>
                <button type="button" class="min-h-11 justify-self-center rounded-xl bg-emerald-800 px-5 text-sm font-bold text-white" @click="loadMarketplace(1)">Try again</button>
            </div>

            <div v-else-if="items.length === 0" class="grid justify-items-center gap-3 rounded-3xl border border-dashed border-stone-300 bg-white px-5 py-12 text-center">
                <span class="grid size-14 place-items-center rounded-full bg-emerald-50 text-3xl" aria-hidden="true">🌱</span>
                <div>
                    <h3 class="font-bold text-stone-950">No products matched these filters</h3>
                    <p class="mt-1 text-sm text-stone-600">Clear your search or filters to browse items across all nurseries.</p>
                </div>
                <button type="button" class="min-h-11 rounded-xl border border-stone-300 px-5 text-sm font-bold" @click="clearFilters">Clear all filters</button>
            </div>

            <section v-else class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3" aria-label="Marketplace products">
                <article
                    v-for="item in items"
                    :key="item.id"
                    class="group flex flex-col overflow-hidden rounded-2xl border border-stone-200 bg-white shadow-sm transition hover:-translate-y-0.5 hover:shadow-md"
                >
                    <div class="relative aspect-[4/3] overflow-hidden bg-gradient-to-br from-lime-50 via-emerald-50 to-amber-50">
                        <img
                            v-if="hasWorkingImage(item)"
                            :src="item.image_url || ''"
                            :alt="`${item.variety.name} ${item.type}`"
                            class="size-full object-cover transition duration-300 group-hover:scale-[1.02]"
                            loading="lazy"
                            @error="markImageBroken(item)"
                        >
                        <div v-else class="grid size-full place-content-center justify-items-center gap-2 text-emerald-900">
                            <span class="text-5xl" aria-hidden="true">{{ item.type === 'plant' ? '🌱' : '🪴' }}</span>
                            <span class="rounded-full bg-white/80 px-3 py-1 text-xs font-semibold">Photo coming soon</span>
                        </div>
                        <span class="pointer-events-none absolute left-3 top-3 z-10 rounded-full bg-white/95 px-2.5 py-1 text-xs font-bold capitalize text-emerald-950 shadow-sm">
                            {{ fruitEmoji(item.variety.fruit_type) }} {{ item.variety.fruit_type }}
                        </span>
                        <span class="pointer-events-none absolute bottom-3 right-3 z-10 rounded-full bg-white/95 px-2.5 py-1 text-[11px] font-bold text-emerald-900 shadow-sm">
                            {{ item.available_stock }} in stock
                        </span>
                        <button
                            v-if="hasWorkingImage(item)"
                            type="button"
                            class="absolute inset-0 cursor-zoom-in"
                            :aria-label="`View ${item.variety.name} photo`"
                            @click="lightboxItem = item"
                        ></button>
                    </div>

                    <div class="flex flex-1 flex-col justify-between gap-3 p-4">
                        <div class="grid gap-2">
                            <div class="flex items-start justify-between gap-2">
                                <h3 class="text-base font-bold leading-snug text-stone-950">{{ item.variety.name }}</h3>
                                <span class="shrink-0 rounded-full bg-stone-100 px-2.5 py-0.5 text-xs font-semibold text-stone-700">
                                    {{ item.type === 'plant' ? `${item.age_label} plant` : 'Budwood' }}
                                </span>
                            </div>

                            <div class="flex flex-wrap items-center justify-between gap-2 text-xs">
                                <a :href="`/n/${item.nursery.slug}`" class="font-bold text-emerald-900 hover:underline">
                                    🏡 {{ item.nursery.name }}
                                </a>
                                <span class="text-stone-500">
                                    {{ item.nursery.delivery_enabled ? (Number(item.nursery.delivery_fee) > 0 ? `Delivery ₹${formatInr(item.nursery.delivery_fee)}` : 'Free delivery') : 'Pickup only' }}
                                </span>
                            </div>

                            <button
                                v-if="item.comparison.sellers_count > 1"
                                type="button"
                                class="justify-self-start rounded-lg bg-amber-50 px-2.5 py-1 text-xs font-bold text-amber-950 transition hover:bg-amber-100"
                                @click="openCompareModal(item)"
                            >
                                ⚖️ Compare {{ item.comparison.sellers_count }} nurseries (from ₹{{ formatInr(item.comparison.min_price) }})
                            </button>
                        </div>

                        <div class="grid gap-2.5 border-t border-stone-100 pt-3">
                            <div class="flex items-center justify-between gap-3">
                                <p class="text-xl font-extrabold tracking-tight text-emerald-950">
                                    ₹{{ formatInr(item.price) }}<span class="text-xs font-medium text-stone-600"> / {{ item.unit }}</span>
                                </p>

                                <template v-if="canOrderFromNursery(item.nursery)">
                                    <div v-if="activeCartItemFor(item)" class="flex min-h-10 items-center gap-1 rounded-xl border border-emerald-800 bg-emerald-50 p-1">
                                        <button type="button" :disabled="cartBusy" class="grid size-8 place-items-center rounded-lg bg-white text-base font-extrabold text-emerald-950 shadow-sm" @click="updateCartQuantity(activeCartItemFor(item)!, activeCartItemFor(item)!.quantity - 1)">−</button>
                                        <button type="button" class="min-w-7 px-1 text-center text-sm font-extrabold text-emerald-950" @click="openCartDrawer('cart')">{{ activeCartItemFor(item)!.quantity }}</button>
                                        <button type="button" :disabled="cartBusy || activeCartItemFor(item)!.quantity >= item.available_stock" class="grid size-8 place-items-center rounded-lg bg-emerald-800 text-base font-extrabold text-white shadow-sm disabled:opacity-40" @click="updateCartQuantity(activeCartItemFor(item)!, activeCartItemFor(item)!.quantity + 1)">+</button>
                                    </div>
                                    <button
                                        v-else
                                        type="button"
                                        :disabled="cartBusy || item.available_stock < 1"
                                        class="inline-flex min-h-10 items-center justify-center gap-1 rounded-xl bg-emerald-800 px-4 text-sm font-bold text-white transition hover:bg-emerald-900 disabled:opacity-40"
                                        @click="addToCart(item)"
                                    >+ Add to cart</button>
                                </template>
                                <a
                                    v-else
                                    :href="`/n/${item.nursery.slug}`"
                                    class="inline-flex min-h-10 items-center justify-center rounded-xl border border-emerald-800 px-3 text-xs font-bold text-emerald-900"
                                >Visit store →</a>
                            </div>
                        </div>
                    </div>
                </article>
            </section>

            <!-- Pagination -->
            <nav v-if="!loading && lastPage > 1" class="flex items-center justify-between border-t border-stone-200 pt-4 text-sm">
                <span class="text-stone-600">Page {{ currentPage }} of {{ lastPage }} · {{ totalItems }} items</span>
                <div class="flex gap-2">
                    <button type="button" :disabled="currentPage <= 1" class="min-h-11 rounded-xl border border-stone-300 px-4 font-bold disabled:opacity-40" @click="loadMarketplace(currentPage - 1)">Previous</button>
                    <button type="button" :disabled="currentPage >= lastPage" class="min-h-11 rounded-xl border border-stone-300 px-4 font-bold disabled:opacity-40" @click="loadMarketplace(currentPage + 1)">Next</button>
                </div>
            </nav>
        </section>

        <!-- Compare Sellers Modal -->
        <div v-if="compareVariety" class="fixed inset-0 z-50 grid place-items-center bg-stone-950/50 p-4" role="dialog" aria-modal="true" @click.self="closeCompareModal">
            <div class="max-h-[85vh] w-full max-w-2xl overflow-y-auto rounded-3xl bg-white p-5 shadow-2xl sm:p-6">
                <div class="flex items-start justify-between gap-3 border-b pb-3">
                    <div>
                        <p class="text-xs font-bold uppercase tracking-wide text-emerald-800">Rate Comparison · {{ compareVariety.fruit_type }}</p>
                        <h2 class="text-xl font-extrabold text-stone-950">{{ compareVariety.name }}</h2>
                    </div>
                    <button type="button" class="grid size-9 place-items-center rounded-xl border text-lg font-bold" @click="closeCompareModal">×</button>
                </div>
                <div v-if="compareLoading" class="py-10 text-center text-sm text-stone-600">Comparing nursery rates…</div>
                <ul v-else class="mt-4 grid gap-3">
                    <li v-for="(offer, index) in compareOffers" :key="offer.id" class="flex flex-wrap items-center justify-between gap-3 rounded-2xl border p-4" :class="index === 0 ? 'border-emerald-700 bg-emerald-50/40' : 'border-stone-200'">
                        <div class="grid gap-1">
                            <div class="flex flex-wrap items-center gap-2">
                                <a :href="`/n/${offer.nursery.slug}`" class="font-bold text-stone-950 hover:underline">{{ offer.nursery.name }}</a>
                                <span v-if="index === 0" class="rounded-full bg-emerald-800 px-2 py-0.5 text-[10px] font-bold text-white">Lowest rate</span>
                            </div>
                            <p class="text-xs text-stone-600">
                                {{ offer.type === 'plant' ? `${offer.age_label} plant` : 'Budwood' }} · {{ offer.available_stock }} in stock
                                · {{ offer.nursery.delivery_enabled ? (Number(offer.nursery.delivery_fee) > 0 ? `Delivery ₹${formatInr(offer.nursery.delivery_fee)}` : 'Free delivery') : 'Pickup only' }}
                            </p>
                            <p v-if="offer.nursery.address" class="text-xs text-stone-500">{{ offer.nursery.address }}</p>
                        </div>
                        <div class="flex items-center gap-3">
                            <p class="text-lg font-extrabold text-emerald-950">₹{{ formatInr(offer.price) }}<span class="text-xs font-normal text-stone-600">/{{ offer.unit }}</span></p>
                            <button
                                v-if="canOrderFromNursery(offer.nursery)"
                                type="button"
                                :disabled="cartBusy"
                                class="min-h-10 rounded-xl bg-emerald-800 px-3.5 text-xs font-bold text-white"
                                @click="addToCart(offer)"
                            >+ Add</button>
                            <a :href="`/n/${offer.nursery.slug}`" class="rounded-xl border border-stone-300 px-3 py-2 text-xs font-bold">Store</a>
                        </div>
                    </li>
                </ul>
            </div>
        </div>

        <!-- Switch Nursery Cart Prompt -->
        <div v-if="switchNurseryCandidate" class="fixed inset-0 z-50 grid place-items-center bg-stone-950/50 p-4" role="dialog" aria-modal="true">
            <div class="grid w-full max-w-md gap-4 rounded-3xl bg-white p-6 shadow-2xl">
                <h2 class="text-lg font-extrabold text-stone-950">Start cart with a different nursery?</h2>
                <p class="text-sm leading-6 text-stone-600">
                    Your cart currently contains items from <b>{{ activeCartNursery?.name }}</b>. Each order can include items from one nursery at a time.
                </p>
                <div class="grid gap-2 sm:grid-cols-2">
                    <button type="button" class="min-h-11 rounded-xl border border-stone-300 px-4 text-sm font-bold" @click="switchNurseryCandidate = null; openCartDrawer('cart')">Keep current cart</button>
                    <button type="button" :disabled="cartBusy" class="min-h-11 rounded-xl bg-emerald-800 px-4 text-sm font-bold text-white" @click="addToCart(switchNurseryCandidate!, true)">Start new cart</button>
                </div>
            </div>
        </div>

        <!-- Lightbox -->
        <div v-if="lightboxItem" class="fixed inset-0 z-50 grid place-items-center bg-black/80 p-4" role="dialog" aria-modal="true" @click.self="lightboxItem = null">
            <button type="button" class="absolute right-4 top-4 grid size-11 place-items-center rounded-full bg-white/15 text-2xl text-white" @click="lightboxItem = null">×</button>
            <img :src="lightboxItem.image_url || ''" :alt="lightboxItem.variety.name" class="max-h-[80vh] rounded-2xl object-contain">
        </div>

        <!-- Cart / Auth / Checkout / Orders Drawer -->
        <div v-if="cartOpen" class="fixed inset-0 z-50 flex justify-end bg-stone-950/50 backdrop-blur-xs" role="dialog" aria-modal="true" @click.self="closeCartDrawer">
            <aside class="flex h-full w-full max-w-md flex-col bg-white shadow-2xl">
                <header class="flex items-center justify-between gap-3 border-b border-stone-200 px-5 py-4">
                    <div>
                        <h2 class="text-lg font-extrabold text-stone-950">
                            {{
                                drawerView === 'cart' ? 'Your Cart'
                                : drawerView === 'auth' ? (authMode === 'login' ? 'Sign In' : 'Create Account')
                                : drawerView === 'checkout' ? 'Checkout'
                                : drawerView === 'orders' ? 'My Orders'
                                : 'Order Confirmed'
                            }}
                        </h2>
                        <p class="text-xs text-stone-600">{{ activeCartNursery?.name ?? customerUser?.name ?? 'Nursery Saathi' }}</p>
                    </div>
                    <button type="button" class="grid size-10 place-items-center rounded-xl border border-stone-300 text-xl font-bold text-stone-700" @click="closeCartDrawer">×</button>
                </header>

                <div class="flex-1 overflow-y-auto overflow-x-hidden px-5 py-4">
                    <div v-if="cartError" class="mb-4 rounded-xl border border-red-200 bg-red-50 px-3.5 py-3 text-sm font-semibold text-red-900" role="alert">{{ cartError }}</div>

                    <template v-if="drawerView === 'cart'">
                        <div v-if="!cart || cart.items.length === 0" class="grid justify-items-center gap-3 py-14 text-center">
                            <span class="grid size-16 place-items-center rounded-full bg-emerald-50 text-3xl" aria-hidden="true">🛒</span>
                            <p class="font-bold text-stone-900">Your cart is currently empty</p>
                        </div>
                        <ul v-else class="grid gap-3">
                            <li v-for="entry in cart.items" :key="entry.id" class="grid gap-2 rounded-2xl border border-stone-200 p-3.5">
                                <div class="flex items-start justify-between gap-3">
                                    <div>
                                        <p class="font-bold text-stone-950">{{ entry.variety_name }}</p>
                                        <p class="text-xs capitalize text-stone-600">{{ entry.fruit_type }} · ₹{{ formatInr(entry.unit_price) }} / {{ entry.unit }}</p>
                                    </div>
                                    <button type="button" :disabled="cartBusy" class="text-xs font-bold text-red-700 underline" @click="removeCartItem(entry)">Remove</button>
                                </div>
                                <div class="flex items-center justify-between pt-1">
                                    <div class="flex items-center gap-1 rounded-xl border border-stone-300 p-1">
                                        <button type="button" :disabled="cartBusy" class="grid size-8 place-items-center rounded-lg bg-stone-100 font-bold" @click="updateCartQuantity(entry, entry.quantity - 1)">−</button>
                                        <span class="min-w-8 text-center text-sm font-bold">{{ entry.quantity }}</span>
                                        <button type="button" :disabled="cartBusy || entry.quantity >= entry.available_stock" class="grid size-8 place-items-center rounded-lg bg-stone-100 font-bold disabled:opacity-40" @click="updateCartQuantity(entry, entry.quantity + 1)">+</button>
                                    </div>
                                    <p class="font-extrabold">₹{{ formatInr(entry.line_total) }}</p>
                                </div>
                            </li>
                        </ul>
                    </template>

                    <div v-else-if="drawerView === 'auth'" class="grid gap-4">
                        <div class="grid grid-cols-2 gap-1 rounded-xl bg-stone-100 p-1">
                            <button type="button" class="min-h-10 rounded-lg text-sm font-bold" :class="authMode === 'login' ? 'bg-white text-emerald-950 shadow-sm' : 'text-stone-600'" @click="authMode = 'login'; cartError = ''">Sign In</button>
                            <button type="button" class="min-h-10 rounded-lg text-sm font-bold" :class="authMode === 'register' ? 'bg-white text-emerald-950 shadow-sm' : 'text-stone-600'" @click="authMode = 'register'; cartError = ''">Create Account</button>
                        </div>
                        <form v-if="authMode === 'login'" id="mp-login-form" class="grid gap-3" @submit.prevent="loginCustomer">
                            <label class="grid min-w-0 gap-1 text-xs font-bold">Phone number or Email *<input v-model="loginForm.login" type="text" required class="min-h-11 w-full min-w-0 rounded-xl border border-stone-300 px-3 text-base font-normal"></label>
                            <label class="grid min-w-0 gap-1 text-xs font-bold">Password *<input v-model="loginForm.password" type="password" required class="min-h-11 w-full min-w-0 rounded-xl border border-stone-300 px-3 text-base font-normal"></label>
                        </form>
                        <form v-else id="mp-register-form" class="grid gap-3" @submit.prevent="registerCustomer">
                            <label class="grid min-w-0 gap-1 text-xs font-bold">Full name *<input v-model="registerForm.name" type="text" required class="min-h-11 w-full min-w-0 rounded-xl border border-stone-300 px-3 text-base font-normal"></label>
                            <label class="grid min-w-0 gap-1 text-xs font-bold">Phone number *<input v-model="registerForm.phone" type="tel" required class="min-h-11 w-full min-w-0 rounded-xl border border-stone-300 px-3 text-base font-normal"></label>
                            <label class="grid min-w-0 gap-1 text-xs font-bold">Email (optional)<input v-model="registerForm.email" type="email" class="min-h-11 w-full min-w-0 rounded-xl border border-stone-300 px-3 text-base font-normal"></label>
                            <label class="grid min-w-0 gap-1 text-xs font-bold">Password (min 6) *<input v-model="registerForm.password" type="password" required minlength="6" class="min-h-11 w-full min-w-0 rounded-xl border border-stone-300 px-3 text-base font-normal"></label>
                            <label class="grid min-w-0 gap-1 text-xs font-bold">Confirm password *<input v-model="registerForm.password_confirmation" type="password" required minlength="6" class="min-h-11 w-full min-w-0 rounded-xl border border-stone-300 px-3 text-base font-normal"></label>
                        </form>
                    </div>

                    <PublicCheckoutPanel
                        v-else-if="drawerView === 'checkout'"
                        form-id="mp-checkout-form"
                        :form="checkoutForm"
                        :store="activeStore"
                        :subtotal="cart?.subtotal ?? 0"
                        :is-logged-in="Boolean(customerUser)"
                        :preview="checkoutPreview"
                        :preview-loading="previewLoading"
                        :show-schedule-fields="false"
                        @submit="submitCheckout"
                        @open-auth="openAuthFromCheckout"
                        @refresh-preview="loadCheckoutPreview"
                    />

                    <div v-else-if="drawerView === 'success' && placedOrder" class="grid gap-4 py-4">
                        <div class="rounded-2xl p-5 text-center" :class="placedOrder.status === 'pending_payment' ? 'bg-amber-50' : 'bg-emerald-50'">
                            <span class="mx-auto grid size-14 place-items-center rounded-full text-2xl text-white" :class="placedOrder.status === 'pending_payment' ? 'bg-amber-600' : 'bg-emerald-800'">{{ placedOrder.status === 'pending_payment' ? '⏳' : '✓' }}</span>
                            <h3 class="mt-3 text-xl font-extrabold" :class="placedOrder.status === 'pending_payment' ? 'text-amber-950' : 'text-emerald-950'">{{ placedOrder.status === 'pending_payment' ? 'Payment Pending' : 'Order Confirmed!' }}</h3>
                            <p class="mt-1 text-sm text-stone-700">Order No: <b>{{ placedOrder.order_number }}</b></p>
                            <p v-if="Number(placedOrder.discount_amount ?? 0) > 0" class="mt-1 text-xs font-bold text-emerald-800">
                                Saved ₹{{ formatInr(placedOrder.discount_amount ?? 0) }} ({{ placedOrder.coupon_code || 'Welcome Offer' }})
                            </p>
                            <button v-if="placedOrder.status === 'pending_payment'" type="button" :disabled="cartBusy" class="mt-3 min-h-11 rounded-xl bg-emerald-800 px-5 text-sm font-bold text-white" @click="retryPlacedOrderPayment">{{ cartBusy ? 'Opening Razorpay…' : 'Complete Online Payment' }}</button>
                        </div>
                        <div
                            v-if="!customerUser"
                            class="grid gap-2 rounded-2xl border border-amber-200 bg-amber-50 p-4 text-xs text-amber-950"
                        >
                            <p class="font-extrabold">Save this order & unlock member coupons!</p>
                            <p class="text-amber-900">Set a password to create your account — this order and future discounts will link automatically.</p>
                            <button
                                type="button"
                                class="justify-self-start rounded-xl bg-emerald-800 px-4 py-2 text-xs font-bold text-white"
                                @click="openPostOrderRegistration"
                            >Create Account Now</button>
                        </div>
                    </div>

                    <div v-else-if="drawerView === 'orders'" class="grid gap-3">
                        <div class="flex items-center justify-between rounded-xl bg-stone-50 px-3.5 py-2.5 text-xs">
                            <span>Signed in as <b>{{ customerUser?.name }}</b></span>
                            <button type="button" class="font-bold text-red-700 underline" @click="logoutCustomer">Sign out</button>
                        </div>
                        <div v-if="ordersLoading" class="py-10 text-center text-sm text-stone-600">Loading orders…</div>
                        <div v-else-if="myOrders.length === 0" class="py-10 text-center text-sm text-stone-600">You have not placed any orders yet.</div>
                        <ul v-else class="grid gap-3">
                            <li v-for="order in myOrders" :key="order.id" class="grid gap-2 rounded-2xl border border-stone-200 p-3.5 text-sm">
                                <div class="flex items-start justify-between gap-2">
                                    <div>
                                        <p class="font-bold">{{ order.order_number ?? `#${order.id}` }}</p>
                                        <p class="text-xs text-stone-600">{{ order.nursery?.name }} · {{ order.booking_date }}</p>
                                    </div>
                                    <span class="rounded-full bg-emerald-100 px-2.5 py-0.5 text-xs font-bold capitalize text-emerald-900">{{ order.status }}</span>
                                </div>
                                <div class="flex justify-between border-t border-stone-100 pt-2 text-xs">
                                    <span class="capitalize text-stone-600">{{ order.fulfillment_type ?? 'pickup' }} · {{ order.payment_status }}</span>
                                    <b class="text-sm">₹{{ formatInr(order.total) }}</b>
                                </div>
                            </li>
                        </ul>
                    </div>
                </div>

                <footer class="border-t border-stone-200 bg-stone-50 px-5 py-4">
                    <div v-if="drawerView === 'cart' && cart && cart.items.length > 0" class="grid gap-3">
                        <div class="flex justify-between text-sm"><span>Subtotal ({{ cart.items_count }} items)</span><b>₹{{ formatInr(cart.subtotal) }}</b></div>
                        <button type="button" :disabled="cartBusy || cart.has_unavailable_items" class="min-h-12 w-full rounded-xl bg-emerald-800 px-5 font-bold text-white disabled:opacity-40" @click="openCartDrawer('checkout')">Proceed to checkout</button>
                        <p
                            v-if="!customerUser && (activeStore?.offers?.welcome_discount?.enabled || (activeStore?.offers?.coupons?.length ?? 0) > 0)"
                            class="text-center text-[11px] font-semibold text-emerald-900"
                        >
                            Guest checkout available · Sign up for {{ activeStore?.offers?.welcome_discount?.label || 'member coupons & discounts' }}!
                        </p>
                    </div>
                    <button v-else-if="drawerView === 'auth'" type="submit" :form="authMode === 'login' ? 'mp-login-form' : 'mp-register-form'" :disabled="cartBusy" class="min-h-12 w-full rounded-xl bg-emerald-800 px-5 font-bold text-white">{{ cartBusy ? 'Please wait…' : authMode === 'login' ? 'Sign in & Continue' : 'Create account & Continue' }}</button>
                    <button v-else-if="drawerView === 'checkout'" type="submit" form="mp-checkout-form" :disabled="cartBusy" class="min-h-12 w-full rounded-xl bg-emerald-800 px-5 font-bold text-white">{{ cartBusy ? 'Placing order…' : `Place order · ₹${formatInr(checkoutTotal)}` }}</button>
                    <div v-else-if="drawerView === 'success'" class="grid grid-cols-2 gap-2">
                        <button type="button" class="min-h-12 rounded-xl border border-stone-300 text-sm font-bold" @click="openCartDrawer('orders')">My Orders</button>
                        <button type="button" class="min-h-12 rounded-xl bg-emerald-800 text-sm font-bold text-white" @click="closeCartDrawer">Keep shopping</button>
                    </div>
                    <button v-else-if="drawerView === 'orders'" type="button" class="min-h-12 w-full rounded-xl bg-emerald-800 font-bold text-white" @click="closeCartDrawer">Back to shop</button>
                </footer>
            </aside>
        </div>

        <!-- Mobile floating cart button -->
        <button
            v-if="(cart?.items_count ?? 0) > 0"
            type="button"
            class="fixed inset-x-4 bottom-4 z-30 flex min-h-14 items-center justify-between rounded-2xl bg-emerald-800 px-5 font-bold text-white shadow-xl ring-4 ring-white sm:hidden"
            @click="openCartDrawer('cart')"
        >
            <span>🛒 {{ cart?.items_count }} item(s) · {{ activeCartNursery?.name }}</span>
            <span>₹{{ formatInr(cart?.subtotal ?? 0) }}</span>
        </button>
    </main>
</template>
