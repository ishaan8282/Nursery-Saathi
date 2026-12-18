<script setup lang="ts">
    import { computed, onBeforeUnmount, onMounted, reactive, ref } from 'vue';
    import { openRazorpayCheckout, type RazorpayCheckoutPayload } from './razorpay';

    interface PublicNursery {
        name: string;
        slug: string;
        phone: string | null;
        address: string | null;
        online_orders_enabled: boolean;
        cod_enabled: boolean;
        pickup_enabled: boolean;
        delivery_enabled: boolean;
        delivery_fee: string;
        razorpay_enabled: boolean;
    }

    interface PublicItem {
        id: number;
        image_url: string | null;
        variety: { fruit_type: string; name: string };
        type: 'plant' | 'budwood';
        age_label: string | null;
        unit: 'plant' | 'stick';
        price: string;
        available_stock: number;
        pieces_per_bundle: number | null;
        bundle_price: string | null;
        available_months: number[] | null;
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
    }

    interface PlacedOrder {
        id: number;
        order_number: string | null;
        booking_date?: string;
        status: string;
        fulfillment_type: 'pickup' | 'delivery' | null;
        delivery_fee: string;
        shipping_address: string | null;
        payment_method: string | null;
        payment_status: string;
        total: string;
        nursery?: { id: number; name: string; slug: string; phone: string | null };
        customer?: { id: number; name: string; phone: string };
        lines?: { id: number; item_description: string; quantity: number; rate: string; line_total: string }[];
    }

    interface CustomerAccount {
        id: number;
        name: string;
        phone: string | null;
        email: string | null;
        default_address?: string | null;
        role: 'super_admin' | 'manager' | 'customer';
    }

    interface PublicNurseryPageResponse {
        data: {
            nursery: PublicNursery;
            items: PublicItem[];
            filters: { type_counts: { plant: number; budwood: number }; fruit_types: string[] };
        };
        meta: { current_page: number; last_page: number; total: number };
    }

    const props = defineProps<{ slug: string }>();
    const nursery = ref<PublicNursery | null>(null);
    const items = ref<PublicItem[]>([]);
    const currentPage = ref(1);
    const lastPage = ref(1);
    const totalItems = ref(0);
    const typeCounts = ref({ plant: 0, budwood: 0 });
    const fruitTypes = ref<string[]>([]);
    const selectedType = ref<'plant' | 'budwood'>('plant');
    const selectedFruit = ref('all');
    const searchText = ref('');
    const loading = ref(true);
    const errorMessage = ref('');
    const brokenImageIds = ref<Set<number>>(new Set());
    const cart = ref<CartState | null>(null);
    const cartOpen = ref(false);
    const drawerView = ref<'cart' | 'auth' | 'checkout' | 'success' | 'orders'>('cart');
    const authMode = ref<'login' | 'register'>('login');
    const pendingAuthAction = ref<'checkout' | 'orders' | null>(null);
    const customerUser = ref<CustomerAccount | null>(null);
    const myOrders = ref<PlacedOrder[]>([]);
    const ordersLoading = ref(false);
    const cartBusy = ref(false);
    const cartError = ref('');
    const cartNotice = ref('');
    const placedOrder = ref<PlacedOrder | null>(null);
    const loginForm = reactive({ login: '', password: '' });
    const registerForm = reactive({ name: '', phone: '', email: '', password: '', password_confirmation: '' });
    const checkoutForm = reactive({
        customer_name: '',
        customer_phone: '',
        fulfillment_type: 'pickup' as 'pickup' | 'delivery',
        shipping_address: '',
        expected_delivery_date: '',
        requirement_notes: '',
        payment_method: 'cod' as 'cod' | 'razorpay',
    });
    let searchTimer: ReturnType<typeof setTimeout> | undefined;
    let latestRequest = 0;

    const monthNames = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
    const firstItem = computed(() => totalItems.value === 0 ? 0 : (currentPage.value - 1) * 12 + 1);
    const lastItem = computed(() => Math.min(currentPage.value * 12, totalItems.value));
    const activeTypeCount = computed(() => typeCounts.value[selectedType.value]);
    const canOrderOnline = computed(() => Boolean(
        nursery.value?.online_orders_enabled
        && (nursery.value?.cod_enabled || nursery.value?.razorpay_enabled)
        && (nursery.value?.pickup_enabled || nursery.value?.delivery_enabled),
    ));
    const checkoutDeliveryFee = computed(() => {
        if (checkoutForm.fulfillment_type !== 'delivery') return 0;

        return Number(nursery.value?.delivery_fee ?? 0);
    });
    const checkoutTotal = computed(() => Number(cart.value?.subtotal ?? 0) + checkoutDeliveryFee.value);

    const carouselSlides = [
        { emoji: '🌱', title: 'Fresh fruit plants', text: 'Har plant nursery mein care ke saath taiyar hota hai. Variety, age aur rate catalogue mein pehle hi check karein.', classes: 'from-emerald-800 to-emerald-950' },
        { emoji: '🪴', title: 'Budwood sticks in season', text: 'Grafting ke liye selected budwood sticks. Kaunsi variety kis mahine mein milegi, catalogue mein saaf diya hai.', classes: 'from-lime-800 to-emerald-950' },
        { emoji: '📞', title: 'Phone par booking pakki', text: 'Plant pasand aaya? Nursery ko seedha call karein aur booking pakki karein — koi online jhanjhat nahi.', classes: 'from-teal-800 to-emerald-950' },
        { emoji: '₹', title: 'Seedhe nursery rates', text: 'Har plant aur budwood bundle ka daam catalogue mein khula hai. Beech mein koi commission ya chhupa charge nahi.', classes: 'from-amber-700 to-emerald-950' },
        { emoji: '🍎', title: 'Sahi season, sahi stock', text: 'Har item par available months diye hain, taaki aapko sahi season mein fresh stock hi mile.', classes: 'from-cyan-900 to-emerald-950' },
    ];
    const slidePosition = ref(1);
    const carouselTrack = ref<HTMLElement | null>(null);
    const touchStartX = ref<number | null>(null);
    let autoSlideTimer: ReturnType<typeof setInterval> | undefined;

    const displaySlides = computed(() => [
        { ...carouselSlides[carouselSlides.length - 1], key: 'clone-last', clone: true },
        ...carouselSlides.map((slide) => ({ ...slide, key: slide.title, clone: false })),
        { ...carouselSlides[0], key: 'clone-first', clone: true },
    ]);
    const currentRealSlide = computed(() => {
        const total = carouselSlides.length;
        return (((slidePosition.value - 1) % total) + total) % total;
    });

    function startAutoSlide(): void {
        stopAutoSlide();
        if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) return;
        autoSlideTimer = setInterval(nextSlide, 5000);
    }

    function stopAutoSlide(): void {
        if (autoSlideTimer !== undefined) {
            clearInterval(autoSlideTimer);
            autoSlideTimer = undefined;
        }
    }

    function nextSlide(): void {
        settleOnClone();
        slidePosition.value += 1;
    }

    function snapToRealSlide(position: number): void {
        slidePosition.value = position;
        const track = carouselTrack.value;
        if (track === null) return;
        track.style.transition = 'none';
        track.style.transform = `translateX(-${position * 100}%)`;
        void track.offsetHeight;
        track.style.transition = '';
    }

    function settleOnClone(): void {
        if (slidePosition.value === 0) {
            snapToRealSlide(carouselSlides.length);
        } else if (slidePosition.value === carouselSlides.length + 1) {
            snapToRealSlide(1);
        }
    }

    function moveCarouselBy(delta: number): void {
        settleOnClone();
        slidePosition.value += delta;
        startAutoSlide();
    }

    function goToSlide(index: number): void {
        settleOnClone();
        slidePosition.value = index + 1;
        startAutoSlide();
    }

    function onSlideTransitionEnd(event: TransitionEvent): void {
        if (event.propertyName === 'transform') {
            settleOnClone();
        }
    }

    function onSlideTouchStart(event: TouchEvent): void {
        touchStartX.value = event.touches[0]?.clientX ?? null;
    }

    function onSlideTouchEnd(event: TouchEvent): void {
        if (touchStartX.value === null) return;
        const deltaX = (event.changedTouches[0]?.clientX ?? touchStartX.value) - touchStartX.value;
        touchStartX.value = null;
        if (Math.abs(deltaX) < 40) return;
        moveCarouselBy(deltaX < 0 ? 1 : -1);
    }

    function onCarouselVisibilityChange(): void {
        if (document.hidden) {
            stopAutoSlide();
        } else {
            startAutoSlide();
        }
    }

    function formatInr(amount: string | number): string {
        return new Intl.NumberFormat('en-IN', { maximumFractionDigits: 2 }).format(Number(amount));
    }

    function csrfToken(): string {
        const entry = document.cookie.split('; ').find((cookie) => cookie.startsWith('XSRF-TOKEN='));

        return entry ? decodeURIComponent(entry.slice('XSRF-TOKEN='.length)) : '';
    }

    async function cartRequest<T>(url: string, options: RequestInit = {}): Promise<T> {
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
            throw new Error(validationMessage || payload?.message || 'Request fail ho gayi. Dobara try karein.');
        }

        return payload as T;
    }

    function syncDefaultFulfillmentType(): void {
        if (!nursery.value) return;
        if (checkoutForm.fulfillment_type === 'pickup' && !nursery.value.pickup_enabled && nursery.value.delivery_enabled) {
            checkoutForm.fulfillment_type = 'delivery';
        } else if (checkoutForm.fulfillment_type === 'delivery' && !nursery.value.delivery_enabled && nursery.value.pickup_enabled) {
            checkoutForm.fulfillment_type = 'pickup';
        }
        if (checkoutForm.payment_method === 'razorpay' && !nursery.value.razorpay_enabled && nursery.value.cod_enabled) {
            checkoutForm.payment_method = 'cod';
        } else if (checkoutForm.payment_method === 'cod' && !nursery.value.cod_enabled && nursery.value.razorpay_enabled) {
            checkoutForm.payment_method = 'razorpay';
        }
    }

    function cartItemFor(nurseryItemId: number): CartItemEntry | undefined {
        return cart.value?.items.find((entry) => entry.nursery_item_id === nurseryItemId);
    }

    function showCartNotice(message: string): void {
        cartNotice.value = message;
        window.setTimeout(() => {
            if (cartNotice.value === message) cartNotice.value = '';
        }, 3000);
    }

    async function loadCart(): Promise<void> {
        try {
            const response = await cartRequest<{ data: CartState }>(`/api/public/nurseries/${encodeURIComponent(props.slug)}/cart`);
            cart.value = response.data;
        } catch {
            // Keep storefront usable even if cart fails to load on initial mount.
        }
    }

    async function addToCart(item: PublicItem): Promise<void> {
        cartBusy.value = true;
        cartError.value = '';
        try {
            const response = await cartRequest<{ data: CartState }>(
                `/api/public/nurseries/${encodeURIComponent(props.slug)}/cart/items`,
                { method: 'POST', body: JSON.stringify({ nursery_item_id: item.id, quantity: 1 }) },
            );
            cart.value = response.data;
            showCartNotice(`${item.variety.name} cart mein add ho gaya.`);
        } catch (error) {
            cartError.value = error instanceof Error ? error.message : 'Cart mein add nahi hua.';
            openCartDrawer('cart');
        } finally {
            cartBusy.value = false;
        }
    }

    async function updateCartQuantity(cartItem: CartItemEntry, quantity: number): Promise<void> {
        cartBusy.value = true;
        cartError.value = '';
        try {
            const response = await cartRequest<{ data: CartState }>(
                `/api/public/nurseries/${encodeURIComponent(props.slug)}/cart/items/${cartItem.id}`,
                { method: 'PATCH', body: JSON.stringify({ quantity: Math.max(0, quantity) }) },
            );
            cart.value = response.data;
        } catch (error) {
            cartError.value = error instanceof Error ? error.message : 'Quantity update nahi hui.';
        } finally {
            cartBusy.value = false;
        }
    }

    async function removeCartItem(cartItem: CartItemEntry): Promise<void> {
        cartBusy.value = true;
        cartError.value = '';
        try {
            const response = await cartRequest<{ data: CartState }>(
                `/api/public/nurseries/${encodeURIComponent(props.slug)}/cart/items/${cartItem.id}`,
                { method: 'DELETE' },
            );
            cart.value = response.data;
        } catch (error) {
            cartError.value = error instanceof Error ? error.message : 'Item remove nahi hua.';
        } finally {
            cartBusy.value = false;
        }
    }

    function prefillCheckoutFromUser(account: CustomerAccount): void {
        if (!checkoutForm.customer_name.trim()) checkoutForm.customer_name = account.name;
        if (!checkoutForm.customer_phone.trim() && account.phone) checkoutForm.customer_phone = account.phone;
        if (!checkoutForm.shipping_address.trim() && account.default_address) checkoutForm.shipping_address = account.default_address;
    }

    async function loadCustomerSession(): Promise<void> {
        try {
            const response = await cartRequest<{ data: CustomerAccount }>('/api/me');
            if (response.data.role === 'customer') {
                customerUser.value = response.data;
                prefillCheckoutFromUser(response.data);
            } else {
                customerUser.value = null;
            }
        } catch {
            customerUser.value = null;
        }
    }

    async function loadMyOrders(): Promise<void> {
        if (!customerUser.value) return;
        ordersLoading.value = true;
        cartError.value = '';
        try {
            const response = await cartRequest<{ data: PlacedOrder[] }>('/api/customer/orders');
            myOrders.value = response.data;
        } catch (error) {
            cartError.value = error instanceof Error ? error.message : 'Orders load nahi hue.';
        } finally {
            ordersLoading.value = false;
        }
    }

    async function loginCustomer(): Promise<void> {
        cartBusy.value = true;
        cartError.value = '';
        try {
            await fetch('/sanctum/csrf-cookie', { credentials: 'same-origin' });
            const response = await cartRequest<{ data: CustomerAccount }>('/api/customer/login', {
                method: 'POST',
                body: JSON.stringify(loginForm),
            });
            customerUser.value = response.data;
            prefillCheckoutFromUser(response.data);
            loginForm.password = '';
            await loadCart();
            await continueAfterAuth();
        } catch (error) {
            cartError.value = error instanceof Error ? error.message : 'Sign in nahi ho paya.';
        } finally {
            cartBusy.value = false;
        }
    }

    async function registerCustomer(): Promise<void> {
        cartBusy.value = true;
        cartError.value = '';
        try {
            await fetch('/sanctum/csrf-cookie', { credentials: 'same-origin' });
            const response = await cartRequest<{ data: CustomerAccount }>('/api/customer/register', {
                method: 'POST',
                body: JSON.stringify(registerForm),
            });
            customerUser.value = response.data;
            prefillCheckoutFromUser(response.data);
            registerForm.password = '';
            registerForm.password_confirmation = '';
            await loadCart();
            await continueAfterAuth();
        } catch (error) {
            cartError.value = error instanceof Error ? error.message : 'Account nahi ban paya.';
        } finally {
            cartBusy.value = false;
        }
    }

    async function logoutCustomer(): Promise<void> {
        cartBusy.value = true;
        cartError.value = '';
        try {
            await cartRequest('/api/logout', { method: 'POST' });
            customerUser.value = null;
            myOrders.value = [];
            await loadCart();
            if (drawerView.value === 'checkout' || drawerView.value === 'orders') {
                drawerView.value = 'cart';
            }
            showCartNotice('Sign out ho gaye.');
        } catch (error) {
            cartError.value = error instanceof Error ? error.message : 'Sign out nahi ho paya.';
        } finally {
            cartBusy.value = false;
        }
    }

    async function continueAfterAuth(): Promise<void> {
        const nextAction = pendingAuthAction.value;
        pendingAuthAction.value = null;

        if (nextAction === 'checkout') {
            drawerView.value = 'checkout';
            return;
        }

        if (nextAction === 'orders') {
            drawerView.value = 'orders';
            await loadMyOrders();
            return;
        }

        closeCartDrawer();
        showCartNotice(`Namaste ${customerUser.value?.name ?? ''}!`);
    }

    function openCartDrawer(view: 'cart' | 'auth' | 'checkout' | 'success' | 'orders' = 'cart'): void {
        syncDefaultFulfillmentType();
        cartError.value = '';
        if (view === 'checkout' && !customerUser.value) {
            pendingAuthAction.value = 'checkout';
            authMode.value = 'login';
            drawerView.value = 'auth';
        } else if (view === 'orders' && !customerUser.value) {
            pendingAuthAction.value = 'orders';
            authMode.value = 'login';
            drawerView.value = 'auth';
        } else {
            drawerView.value = view;
            if (view === 'orders') {
                void loadMyOrders();
            }
        }
        cartOpen.value = true;
        document.body.style.overflow = 'hidden';
    }

    function closeCartDrawer(): void {
        cartOpen.value = false;
        document.body.style.overflow = '';
    }

    async function verifyAndConfirmRazorpay(bookingId: number, razorpayPayload: RazorpayCheckoutPayload): Promise<void> {
        const paymentResponse = await openRazorpayCheckout(razorpayPayload);
        const verified = await cartRequest<{ data: PlacedOrder }>(
            `/api/public/nurseries/${encodeURIComponent(props.slug)}/payments/razorpay/verify`,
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
        cartBusy.value = true;
        cartError.value = '';
        try {
            const response = await cartRequest<{ data: PlacedOrder; razorpay: RazorpayCheckoutPayload }>(
                `/api/customer/orders/${placedOrder.value.id}/razorpay/retry`,
                { method: 'POST' },
            );
            await verifyAndConfirmRazorpay(response.data.id, response.razorpay);
        } catch (error) {
            cartError.value = error instanceof Error ? error.message : 'Payment verify nahi hui.';
        } finally {
            cartBusy.value = false;
        }
    }

    async function submitCheckout(): Promise<void> {
        cartBusy.value = true;
        cartError.value = '';
        try {
            const payload = await cartRequest<{ data: PlacedOrder; razorpay?: RazorpayCheckoutPayload }>(
                `/api/public/nurseries/${encodeURIComponent(props.slug)}/checkout`,
                {
                    method: 'POST',
                    body: JSON.stringify({
                        customer_name: checkoutForm.customer_name,
                        customer_phone: checkoutForm.customer_phone,
                        fulfillment_type: checkoutForm.fulfillment_type,
                        shipping_address: checkoutForm.fulfillment_type === 'delivery' ? checkoutForm.shipping_address : null,
                        expected_delivery_date: checkoutForm.expected_delivery_date || null,
                        requirement_notes: checkoutForm.requirement_notes || null,
                        payment_method: checkoutForm.payment_method,
                    }),
                },
            );
            placedOrder.value = payload.data;
            drawerView.value = 'success';
            checkoutForm.requirement_notes = '';
            checkoutForm.expected_delivery_date = '';
            await Promise.all([loadCart(), loadPage(currentPage.value)]);

            if (payload.razorpay) {
                try {
                    await verifyAndConfirmRazorpay(payload.data.id, payload.razorpay);
                } catch (paymentError) {
                    cartError.value = paymentError instanceof Error ? paymentError.message : 'Payment complete nahi hui. Retry karein.';
                }
            }
        } catch (error) {
            cartError.value = error instanceof Error ? error.message : 'Order place nahi hua. Dobara try karein.';
        } finally {
            cartBusy.value = false;
        }
    }

    function hasWorkingImage(item: PublicItem): boolean {
        return item.image_url !== null && !brokenImageIds.value.has(item.id);
    }

    function markImageBroken(item: PublicItem): void {
        brokenImageIds.value = new Set([...brokenImageIds.value, item.id]);
    }

    async function loadPage(page = 1): Promise<void> {
        const requestId = ++latestRequest;
        loading.value = true;
        errorMessage.value = '';

        try {
            const query = new URLSearchParams({
                page: String(page),
                per_page: '12',
                type: selectedType.value,
            });
            if (selectedFruit.value !== 'all') query.set('fruit_type', selectedFruit.value);
            if (searchText.value.trim()) query.set('search', searchText.value.trim());

            const response = await fetch(`/api/public/nurseries/${encodeURIComponent(props.slug)}?${query.toString()}`, {
                headers: { Accept: 'application/json' },
                credentials: 'same-origin',
            });
            const result = await response.json().catch(() => null) as PublicNurseryPageResponse | null;

            if (!response.ok || !result) {
                throw new Error(response.status === 404
                    ? 'Nursery page nahi mili ya abhi available nahi hai.'
                    : 'Page load nahi hui. Dobara try karein.');
            }

            if (requestId !== latestRequest) return;

            brokenImageIds.value = new Set();
            nursery.value = result.data.nursery;
            syncDefaultFulfillmentType();
            startAutoSlide();
            items.value = result.data.items;
            typeCounts.value = result.data.filters.type_counts;
            fruitTypes.value = result.data.filters.fruit_types;
            currentPage.value = result.meta.current_page;
            lastPage.value = result.meta.last_page;
            totalItems.value = result.meta.total;
        } catch (error) {
            if (requestId === latestRequest) {
                errorMessage.value = error instanceof Error ? error.message : 'Page load nahi hui. Dobara try karein.';
            }
        } finally {
            if (requestId === latestRequest) loading.value = false;
        }
    }

    function chooseType(type: 'plant' | 'budwood'): void {
        if (selectedType.value === type) return;
        selectedType.value = type;
        selectedFruit.value = 'all';
        void loadPage(1);
    }

    function chooseFruit(fruitType: string): void {
        selectedFruit.value = fruitType;
        void loadPage(1);
    }

    function searchItems(): void {
        clearTimeout(searchTimer);
        searchTimer = setTimeout(() => { void loadPage(1); }, 300);
    }

    function clearFilters(): void {
        searchText.value = '';
        selectedFruit.value = 'all';
        void loadPage(1);
    }

    const fruitEmojis: Record<string, string> = {
        apple: '🍎',
        apricot: '🍑',
        cherry: '🍒',
        kiwi: '🥝',
        lemon: '🍋',
        mango: '🥭',
        orange: '🍊',
        peach: '🍑',
        pear: '🍐',
        persimmon: '🍊',
        plum: '🫐',
    };

    function fruitEmoji(fruitType: string): string {
        return fruitEmojis[fruitType.toLowerCase()] ?? '🌿';
    }

    function whatsappLink(phone: string, message: string): string {
        let digits = phone.replace(/\D/g, '');
        if (digits.length === 10) {
            digits = `91${digits}`;
        } else if (digits.length === 11 && digits.startsWith('0')) {
            digits = `91${digits.slice(1)}`;
        }
        return `https://wa.me/${digits}?text=${encodeURIComponent(message)}`;
    }

    const shareLink = computed(() => `https://wa.me/?text=${encodeURIComponent(`${nursery.value?.name ?? 'Nursery'} ka catalogue dekhein: ${window.location.href}`)}`);

    const lightboxItem = ref<PublicItem | null>(null);

    function itemShareLink(item: PublicItem): string {
        const text = `${item.variety.name} ${item.type === 'plant' ? 'plant' : 'budwood'} — ₹${formatInr(item.price)} per ${item.unit}`;
        return `https://wa.me/?text=${encodeURIComponent(`${text}\n${window.location.href}`)}`;
    }

    function openLightbox(item: PublicItem): void {
        lightboxItem.value = item;
        document.body.style.overflow = 'hidden';
    }

    function closeLightbox(): void {
        lightboxItem.value = null;
        document.body.style.overflow = '';
    }

    function onLightboxKeydown(event: KeyboardEvent): void {
        if (event.key === 'Escape') {
            closeLightbox();
            closeCartDrawer();
        }
    }

    onMounted(() => {
        void Promise.all([loadPage(), loadCustomerSession().then(() => loadCart())]);
        document.addEventListener('visibilitychange', onCarouselVisibilityChange);
        document.addEventListener('keydown', onLightboxKeydown);
    });

    onBeforeUnmount(() => {
        stopAutoSlide();
        closeLightbox();
        closeCartDrawer();
        document.removeEventListener('visibilitychange', onCarouselVisibilityChange);
        document.removeEventListener('keydown', onLightboxKeydown);
    });
</script>

<template>
    <main class="mx-auto flex min-h-screen w-full max-w-6xl flex-col px-4 pb-28 pt-4 sm:px-6 sm:pb-10 sm:pt-6 lg:px-8">
        <header class="sticky top-0 z-40 flex items-center justify-between gap-3 border-b border-stone-200 bg-stone-50/90 pb-4 pt-2 backdrop-blur">
            <a
                href="/"
                class="flex min-h-11 items-center gap-3"
                aria-label="Nursery Saathi home"
            >
                <span
                    class="grid size-11 shrink-0 place-items-center rounded-2xl bg-emerald-800 text-xl text-white"
                    aria-hidden="true"
                >✿</span>
                <span><span class="block text-sm font-bold text-emerald-950">Nursery Saathi</span><span class="block text-xs text-stone-600">Plants · Budwood · Direct booking</span></span>
            </a>
            <div class="flex items-center gap-2">
                <template v-if="customerUser">
                    <a
                        href="/account"
                        class="inline-flex min-h-11 items-center justify-center gap-1.5 rounded-xl border border-emerald-800 bg-emerald-50 px-3 text-sm font-bold text-emerald-950"
                    >
                        <span aria-hidden="true">👤</span>
                        <span class="hidden sm:inline">{{ customerUser.name }}</span>
                        <span class="sm:hidden">Profile</span>
                    </a>
                    <button
                        type="button"
                        class="inline-flex min-h-11 items-center justify-center gap-1.5 rounded-xl border border-stone-300 bg-white px-3 text-sm font-bold text-stone-800 hover:bg-stone-50"
                        @click="openCartDrawer('orders')"
                    >
                        <span aria-hidden="true">📦</span>
                        <span class="hidden sm:inline">My Orders</span>
                    </button>
                </template>
                <button
                    v-else
                    type="button"
                    class="inline-flex min-h-11 items-center justify-center rounded-xl border border-stone-300 bg-white px-3 text-sm font-bold text-stone-800 hover:bg-stone-50"
                    @click="openCartDrawer('auth')"
                >Sign in</button>
                <button
                    v-if="canOrderOnline || (cart?.items_count ?? 0) > 0"
                    type="button"
                    class="inline-flex min-h-11 items-center justify-center gap-2 rounded-xl bg-emerald-800 px-3.5 text-sm font-bold text-white shadow-sm transition hover:bg-emerald-900"
                    aria-label="Open cart"
                    @click="openCartDrawer('cart')"
                >
                    <span aria-hidden="true">🛒</span>
                    <span>Cart</span>
                    <span
                        v-if="(cart?.items_count ?? 0) > 0"
                        class="rounded-full bg-white px-2 py-0.5 text-xs font-extrabold text-emerald-950"
                    >{{ cart?.items_count }}</span>
                </button>
                <a
                    :href="shareLink"
                    target="_blank"
                    rel="noopener"
                    class="inline-flex min-h-11 items-center justify-center gap-1.5 rounded-xl border border-stone-300 px-3 text-sm font-bold text-stone-800"
                    aria-label="Is nursery page ko WhatsApp par share karein"
                ><span aria-hidden="true">📤</span><span class="hidden sm:inline">Share</span></a>
                <a
                    v-if="nursery?.phone"
                    :href="`tel:${nursery.phone}`"
                    class="hidden min-h-11 items-center justify-center rounded-xl border border-emerald-800 px-4 text-sm font-bold text-emerald-900 sm:inline-flex"
                >Call nursery</a>
            </div>
        </header>

        <div
            v-if="cartNotice"
            class="fixed right-4 top-20 z-40 rounded-xl bg-emerald-900 px-4 py-3 text-sm font-bold text-white shadow-lg"
            role="status"
        >{{ cartNotice }}</div>

        <section class="grid flex-1 content-start gap-6 py-5 sm:gap-8 sm:py-8">
            <section
                v-if="nursery"
                class="relative overflow-hidden rounded-[2rem] bg-emerald-950 text-white"
            >
                <div
                    class="pointer-events-none absolute -right-10 -top-16 size-56 rounded-full border-[28px] border-emerald-800/40 sm:size-72"
                    aria-hidden="true"
                ></div>
                <div class="relative grid gap-4 px-5 pt-6 sm:max-w-2xl sm:px-8 sm:pt-8">
                    <p class="text-xs font-bold uppercase tracking-[0.18em] text-emerald-200">Fruit plants grown with care</p>
                    <div>
                        <h1 class="text-3xl font-extrabold tracking-tight sm:text-4xl">{{ nursery.name }}</h1>
                        <p
                            v-if="nursery.address"
                            class="mt-2 max-w-xl text-sm leading-6 text-emerald-100"
                        >{{ nursery.address }}</p>
                    </div>
                    <div class="flex flex-wrap items-center gap-2 text-xs text-emerald-100"><span
                            v-if="typeCounts.plant + typeCounts.budwood > 0"
                            class="rounded-full bg-white/10 px-3 py-1.5"
                        >{{ typeCounts.plant + typeCounts.budwood }} options available</span><span
                            v-else
                            class="rounded-full bg-white/10 px-3 py-1.5"
                        >Fresh nursery stock</span><span class="rounded-full bg-white/10 px-3 py-1.5">Phone par booking</span></div>
                    <div
                        v-if="nursery.phone"
                        class="mt-1 hidden flex-wrap gap-2 sm:flex"
                    >
                        <a
                            :href="`tel:${nursery.phone}`"
                            class="inline-flex min-h-12 items-center justify-center rounded-xl bg-white px-5 font-bold text-emerald-950"
                        >Call {{ nursery.phone }}</a>
                        <a
                            :href="whatsappLink(nursery.phone, 'Namaste, mujhe nursery ke plants/budwood ke baare mein jaankari chahiye.')"
                            target="_blank"
                            rel="noopener"
                            class="inline-flex min-h-12 items-center justify-center gap-2 rounded-xl bg-[#25d366] px-5 font-bold text-white"
                        ><span aria-hidden="true">💬</span>WhatsApp karein</a>
                    </div>
                </div>

                <div
                    class="relative mt-6"
                    role="region"
                    aria-roledescription="carousel"
                    aria-label="Nursery highlights"
                    @mouseenter="stopAutoSlide"
                    @mouseleave="startAutoSlide"
                    @focusin="stopAutoSlide"
                    @focusout="startAutoSlide"
                    @touchstart.passive="onSlideTouchStart"
                    @touchend.passive="onSlideTouchEnd"
                >
                    <div class="overflow-hidden">
                        <div
                            ref="carouselTrack"
                            class="flex transition-transform duration-700 ease-in-out motion-reduce:transition-none"
                            :style="{ transform: `translateX(-${slidePosition * 100}%)` }"
                            @transitionend="onSlideTransitionEnd"
                        >
                            <article
                                v-for="(slide, index) in displaySlides"
                                :key="slide.key"
                                class="w-full shrink-0 bg-gradient-to-br px-5 pb-12 pt-7 sm:px-8 sm:pt-8"
                                :class="slide.classes"
                                role="group"
                                aria-roledescription="slide"
                                :aria-label="slide.clone ? undefined : `${index} of ${carouselSlides.length}`"
                                :aria-hidden="slide.clone || index - 1 !== currentRealSlide"
                            >
                                <div class="flex items-center gap-4 sm:mx-12 sm:gap-5">
                                    <span
                                        class="shrink-0 text-5xl font-extrabold sm:text-6xl"
                                        aria-hidden="true"
                                    >{{ slide.emoji }}</span>
                                    <div>
                                        <h2 class="text-xl font-extrabold tracking-tight sm:text-2xl">{{ slide.title }}</h2>
                                        <p class="mt-1.5 max-w-xl text-sm leading-6 text-white/85">{{ slide.text }}</p>
                                    </div>
                                </div>
                            </article>
                        </div>
                        <div
                            class="pointer-events-none absolute inset-x-0 top-0 z-10 h-10 bg-gradient-to-b from-emerald-950 to-transparent"
                            aria-hidden="true"
                        ></div>
                    </div>
                    <button
                        type="button"
                        class="absolute left-3 top-1/2 hidden size-11 -translate-y-1/2 place-items-center rounded-full bg-white/15 text-2xl leading-none backdrop-blur transition hover:bg-white/30 sm:grid"
                        aria-label="Previous slide"
                        @click="moveCarouselBy(-1)"
                    ><span aria-hidden="true">‹</span></button>
                    <button
                        type="button"
                        class="absolute right-3 top-1/2 hidden size-11 -translate-y-1/2 place-items-center rounded-full bg-white/15 text-2xl leading-none backdrop-blur transition hover:bg-white/30 sm:grid"
                        aria-label="Next slide"
                        @click="moveCarouselBy(1)"
                    ><span aria-hidden="true">›</span></button>
                    <div class="absolute inset-x-0 bottom-2.5 flex justify-center">
                        <button
                            v-for="(slide, index) in carouselSlides"
                            :key="slide.title"
                            type="button"
                            class="grid h-8 w-8 place-items-center"
                            :aria-label="`Slide ${index + 1}: ${slide.title}`"
                            :aria-current="index === currentRealSlide"
                            @click="goToSlide(index)"
                        ><span
                                class="block h-2.5 rounded-full transition-all duration-300"
                                :class="index === currentRealSlide ? 'w-7 bg-white' : 'w-2.5 bg-white/40'"
                            ></span></button>
                    </div>
                    <span
                        class="absolute bottom-4 right-5 text-xs font-bold tracking-wide text-white/85"
                        aria-hidden="true"
                    >{{ currentRealSlide + 1 }} / {{ carouselSlides.length }}</span>
                </div>
            </section>

            <section
                class="grid gap-4"
                aria-label="Browse nursery catalogue"
            >
                <div class="flex flex-col gap-1 sm:flex-row sm:items-end sm:justify-between">
                    <div>
                        <p class="text-sm font-semibold text-emerald-800">Browse catalogue</p>
                        <h2 class="text-2xl font-extrabold tracking-tight text-stone-950 sm:text-3xl">Find your next plant</h2>
                    </div>
                    <p
                        v-if="!loading && !errorMessage"
                        class="text-sm text-stone-600"
                    >{{ totalItems }} {{ selectedType === 'plant' ? 'plant' : 'budwood' }} options</p>
                </div>

                <div
                    class="grid grid-cols-2 gap-2 rounded-2xl bg-stone-100 p-1.5"
                    role="tablist"
                    aria-label="Choose catalogue section"
                >
                    <button
                        type="button"
                        role="tab"
                        :aria-selected="selectedType === 'plant'"
                        class="flex min-h-14 items-center justify-center gap-2 rounded-xl px-3 text-sm font-bold transition"
                        :class="selectedType === 'plant' ? 'bg-white text-emerald-950 shadow-sm' : 'text-stone-600'"
                        @click="chooseType('plant')"
                    ><span aria-hidden="true">🌱</span> Plants <span
                            class="rounded-full px-2 py-0.5 text-xs"
                            :class="selectedType === 'plant' ? 'bg-emerald-100 text-emerald-900' : 'bg-stone-200'"
                        >{{ typeCounts.plant }}</span></button>
                    <button
                        type="button"
                        role="tab"
                        :aria-selected="selectedType === 'budwood'"
                        class="flex min-h-14 items-center justify-center gap-2 rounded-xl px-3 text-sm font-bold transition"
                        :class="selectedType === 'budwood' ? 'bg-white text-emerald-950 shadow-sm' : 'text-stone-600'"
                        @click="chooseType('budwood')"
                    ><span aria-hidden="true">🪴</span> Budwood <span
                            class="rounded-full px-2 py-0.5 text-xs"
                            :class="selectedType === 'budwood' ? 'bg-emerald-100 text-emerald-900' : 'bg-stone-200'"
                        >{{ typeCounts.budwood }}</span></button>
                </div>

                <div class="grid gap-3 rounded-2xl border border-stone-200 bg-white p-3 shadow-sm sm:p-4">
                    <label class="relative block"><span class="sr-only">Search varieties</span><span
                            class="pointer-events-none absolute left-4 top-1/2 -translate-y-1/2 text-lg text-stone-500"
                            aria-hidden="true"
                        >⌕</span><input
                            v-model="searchText"
                            type="search"
                            maxlength="150"
                            placeholder="Search variety, e.g. Fuji"
                            class="min-h-12 w-full rounded-xl border border-stone-300 bg-stone-50 pl-11 pr-4 text-base outline-none focus:border-emerald-700 focus:ring-2 focus:ring-emerald-700/15"
                            @input="searchItems"
                        ></label>
                    <div
                        class="flex gap-2 overflow-x-auto pb-1"
                        aria-label="Filter by fruit type"
                    ><button
                            type="button"
                            class="min-h-10 shrink-0 rounded-full border px-4 text-sm font-bold"
                            :class="selectedFruit === 'all' ? 'border-emerald-900 bg-emerald-900 text-white' : 'border-stone-300 bg-white text-stone-700'"
                            @click="chooseFruit('all')"
                        >All {{ selectedType === 'plant' ? 'plants' : 'budwood' }}</button><button
                            v-for="fruitType in fruitTypes"
                            :key="fruitType"
                            type="button"
                            class="min-h-10 shrink-0 rounded-full border px-4 text-sm font-semibold capitalize"
                            :class="selectedFruit === fruitType ? 'border-emerald-900 bg-emerald-900 text-white' : 'border-stone-300 bg-white text-stone-700'"
                            @click="chooseFruit(fruitType)"
                        ><span aria-hidden="true">{{ fruitEmoji(fruitType) }}</span> {{ fruitType }}</button></div>
                </div>
            </section>

            <div
                v-if="loading"
                class="grid gap-3 sm:grid-cols-2 xl:grid-cols-3"
                role="status"
                aria-label="Loading catalogue"
            >
                <div
                    v-for="skeleton in 6"
                    :key="skeleton"
                    class="overflow-hidden rounded-2xl border border-stone-200 bg-white"
                >
                    <div class="aspect-[4/3] animate-pulse bg-emerald-50"></div>
                    <div class="grid gap-3 p-4">
                        <div class="h-4 w-2/3 animate-pulse rounded bg-stone-100"></div>
                        <div class="h-12 animate-pulse rounded-xl bg-stone-100"></div>
                    </div>
                </div>
            </div>

            <div
                v-else-if="errorMessage"
                class="grid gap-4 rounded-2xl border border-red-200 bg-red-50 px-5 py-8 text-center"
                role="alert"
            >
                <p class="text-sm leading-6 text-red-900">{{ errorMessage }}</p><button
                    type="button"
                    class="min-h-12 justify-self-center rounded-xl bg-emerald-800 px-5 font-bold text-white"
                    @click="loadPage(currentPage)"
                >Try again</button>
            </div>

            <section
                v-else-if="items.length === 0"
                class="grid justify-items-center gap-3 rounded-3xl border border-dashed border-stone-300 bg-white px-5 py-10 text-center sm:py-14"
            >
                <span
                    class="grid size-16 place-items-center rounded-full bg-emerald-50 text-3xl"
                    aria-hidden="true"
                >{{ selectedType === 'plant' ? '🌱' : '🪴' }}</span>
                <div>
                    <h3 class="font-bold text-stone-950">{{ searchText || selectedFruit !== 'all' ? 'Is search mein items nahi mile' : `Abhi ${selectedType === 'plant' ? 'plants' : 'budwood'} available nahi hain` }}</h3>
                    <p class="mt-1 text-sm text-stone-600">Search badlein ya nursery se seedha poochhein.</p>
                </div>
                <button
                    v-if="searchText || selectedFruit !== 'all'"
                    type="button"
                    class="min-h-11 rounded-xl border border-stone-300 px-4 text-sm font-bold"
                    @click="clearFilters"
                >Clear filters</button>
                <a
                    v-if="nursery?.phone"
                    :href="`tel:${nursery.phone}`"
                    class="inline-flex min-h-12 items-center justify-center rounded-xl bg-emerald-800 px-5 font-bold text-white"
                >Call nursery</a>
                <a
                    v-if="nursery?.phone"
                    :href="whatsappLink(nursery.phone, 'Namaste, mujhe nursery ke plants/budwood ke baare mein jaankari chahiye.')"
                    target="_blank"
                    rel="noopener"
                    class="inline-flex min-h-12 items-center justify-center gap-2 rounded-xl bg-[#25d366] px-5 font-bold text-white"
                ><span aria-hidden="true">💬</span>WhatsApp par poochhein</a>
            </section>

            <section
                v-else
                class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3"
                aria-label="Available nursery items"
            >
                <article
                    v-for="item in items"
                    :key="item.id"
                    class="group flex flex-col overflow-hidden rounded-2xl border border-stone-200 bg-white shadow-sm transition hover:-translate-y-0.5 hover:shadow-md"
                >
                    <div class="relative aspect-[4/3] overflow-hidden bg-gradient-to-br from-lime-50 via-emerald-50 to-amber-50">
                        <img
                            v-if="hasWorkingImage(item)"
                            :src="item.image_url || ''"
                            :alt="`${item.variety.name} ${selectedType === 'plant' ? 'plant' : 'budwood'}`"
                            class="size-full object-cover transition duration-300 group-hover:scale-[1.02]"
                            loading="lazy"
                            decoding="async"
                            @error="markImageBroken(item)"
                        >
                        <div
                            v-else
                            class="grid size-full place-content-center justify-items-center gap-2 text-emerald-900"
                            role="img"
                            :aria-label="`Photo for ${item.variety.name} coming soon`"
                        ><span
                                class="text-5xl"
                                aria-hidden="true"
                            >{{ item.type === 'plant' ? '🌱' : '🪴' }}</span><span class="rounded-full bg-white/80 px-3 py-1 text-xs font-semibold">Photo coming soon</span></div>
                        <span class="pointer-events-none absolute left-3 top-3 z-10 rounded-full bg-white/95 px-2.5 py-1 text-xs font-bold capitalize text-emerald-950 shadow-sm"><span aria-hidden="true">{{ fruitEmoji(item.variety.fruit_type) }}</span> {{ item.variety.fruit_type }}</span>
                        <a
                            :href="itemShareLink(item)"
                            target="_blank"
                            rel="noopener"
                            class="absolute right-3 top-3 z-10 grid size-9 place-items-center rounded-full bg-white/95 text-sm text-stone-700 shadow-sm transition hover:bg-white"
                            :aria-label="`WhatsApp par ${item.variety.name} share karein`"
                        ><span aria-hidden="true">📤</span></a>
                        <span class="pointer-events-none absolute bottom-3 right-3 z-10 rounded-full bg-white/95 px-2.5 py-1 text-[11px] font-bold text-emerald-900 shadow-sm">{{ item.available_stock }} in stock</span>
                        <button
                            v-if="hasWorkingImage(item)"
                            type="button"
                            class="absolute inset-0 cursor-zoom-in"
                            :aria-label="`View ${item.variety.name} photo large`"
                            @click="openLightbox(item)"
                        ></button>
                    </div>
                    <div class="flex flex-1 flex-col justify-between gap-3.5 p-4">
                        <div class="grid gap-2">
                            <div class="flex items-start justify-between gap-2">
                                <h3 class="text-base font-bold leading-snug text-stone-950">{{ item.variety.name }}</h3>
                                <span class="shrink-0 rounded-full bg-stone-100 px-2.5 py-0.5 text-xs font-semibold text-stone-700">
                                    {{ item.type === 'plant' ? `${item.age_label} plant` : 'Budwood' }}
                                </span>
                            </div>
                            <p
                                v-if="item.bundle_price"
                                class="text-xs font-semibold text-amber-900"
                            >Bundle ({{ item.pieces_per_bundle }} sticks): ₹{{ formatInr(item.bundle_price) }}</p>
                            <div
                                v-if="item.available_months?.length"
                                class="flex flex-wrap items-center gap-1.5 text-xs text-stone-600"
                            >
                                <span class="font-semibold">Season:</span>
                                <span>{{ item.available_months.map((month) => monthNames[month - 1]).join(', ') }}</span>
                            </div>
                        </div>

                        <div class="grid gap-2.5">
                            <div class="flex items-center justify-between gap-3">
                                <div>
                                    <p class="text-xl font-extrabold tracking-tight text-emerald-950">
                                        ₹{{ formatInr(item.price) }}<span class="text-xs font-medium text-stone-600"> / {{ item.unit }}</span>
                                    </p>
                                </div>
                                <template v-if="canOrderOnline">
                                    <div
                                        v-if="cartItemFor(item.id)"
                                        class="flex min-h-10 items-center gap-1 rounded-xl border border-emerald-800 bg-emerald-50 p-1"
                                    >
                                        <button
                                            type="button"
                                            :disabled="cartBusy"
                                            class="grid size-8 place-items-center rounded-lg bg-white text-base font-extrabold text-emerald-950 shadow-sm disabled:opacity-50"
                                            :aria-label="`Decrease ${item.variety.name} quantity`"
                                            @click="updateCartQuantity(cartItemFor(item.id)!, cartItemFor(item.id)!.quantity - 1)"
                                        >−</button>
                                        <button
                                            type="button"
                                            class="min-w-7 px-1 text-center text-sm font-extrabold text-emerald-950"
                                            @click="openCartDrawer('cart')"
                                        >{{ cartItemFor(item.id)!.quantity }}</button>
                                        <button
                                            type="button"
                                            :disabled="cartBusy || cartItemFor(item.id)!.quantity >= item.available_stock"
                                            class="grid size-8 place-items-center rounded-lg bg-emerald-800 text-base font-extrabold text-white shadow-sm disabled:opacity-40"
                                            :aria-label="`Increase ${item.variety.name} quantity`"
                                            @click="updateCartQuantity(cartItemFor(item.id)!, cartItemFor(item.id)!.quantity + 1)"
                                        >+</button>
                                    </div>
                                    <button
                                        v-else
                                        type="button"
                                        :disabled="cartBusy || item.available_stock < 1"
                                        class="inline-flex min-h-10 items-center justify-center gap-1.5 rounded-xl bg-emerald-800 px-4 text-sm font-bold text-white transition hover:bg-emerald-900 disabled:opacity-40"
                                        @click="addToCart(item)"
                                    >
                                        <span aria-hidden="true">+</span>
                                        <span>{{ item.available_stock < 1 ? 'Out of stock' : 'Add to cart' }}</span>
                                    </button>
                                </template>
                            </div>

                            <div
                                v-if="nursery?.phone && canOrderOnline"
                                class="flex items-center justify-between border-t border-stone-100 pt-2.5 text-xs font-semibold text-stone-600"
                            >
                                <a
                                    :href="`tel:${nursery.phone}`"
                                    class="inline-flex items-center gap-1 text-stone-700 hover:text-emerald-900"
                                ><span aria-hidden="true">📞</span>Call nursery</a>
                                <a
                                    :href="whatsappLink(nursery.phone, `Namaste, mujhe ${item.variety.name} ${item.type === 'plant' ? 'plant' : 'budwood'} ke baare mein jaankari chahiye.`)"
                                    target="_blank"
                                    rel="noopener"
                                    class="inline-flex items-center gap-1 text-emerald-800 hover:text-emerald-950"
                                    :aria-label="`WhatsApp par ${item.variety.name} ke baare mein poochhein`"
                                ><span aria-hidden="true">💬</span>Ask on WhatsApp</a>
                            </div>
                            <div
                                v-else-if="nursery?.phone"
                                class="flex gap-2 border-t border-stone-100 pt-2.5"
                            >
                                <a
                                    :href="`tel:${nursery.phone}`"
                                    class="inline-flex min-h-10 flex-1 items-center justify-center rounded-xl border border-emerald-800 px-3 text-xs font-bold text-emerald-900 transition hover:bg-emerald-50"
                                >Call to book</a>
                                <a
                                    :href="whatsappLink(nursery.phone, `Namaste, mujhe ${item.variety.name} ${item.type === 'plant' ? 'plant' : 'budwood'} ke baare mein jaankari chahiye.`)"
                                    target="_blank"
                                    rel="noopener"
                                    class="inline-flex min-h-10 flex-1 items-center justify-center gap-1.5 rounded-xl bg-[#25d366] px-3 text-xs font-bold text-white"
                                    :aria-label="`WhatsApp par ${item.variety.name} ke baare mein poochhein`"
                                ><span aria-hidden="true">💬</span>WhatsApp</a>
                            </div>
                        </div>
                    </div>
                </article>
            </section>

            <nav
                v-if="!loading && !errorMessage && totalItems > 0"
                class="flex flex-col gap-3 border-t border-stone-200 pt-4 sm:flex-row sm:items-center sm:justify-between"
                aria-label="Available item pages"
            >
                <p class="text-center text-sm text-stone-600 sm:text-left">Showing {{ firstItem }}–{{ lastItem }} of {{ totalItems }}</p>
                <div class="grid grid-cols-2 gap-2"><button
                        type="button"
                        :disabled="currentPage === 1"
                        class="min-h-12 rounded-xl border border-stone-300 px-5 font-bold disabled:opacity-40"
                        @click="loadPage(currentPage - 1)"
                    >Previous</button><button
                        type="button"
                        :disabled="currentPage === lastPage"
                        class="min-h-12 rounded-xl border border-stone-300 px-5 font-bold disabled:opacity-40"
                        @click="loadPage(currentPage + 1)"
                    >Next</button></div>
            </nav>
        </section>

        <footer class="border-t border-stone-200 pb-2 pt-5 text-center">
            <p class="font-bold text-stone-900">{{ nursery?.name ?? 'Nursery Saathi' }}</p>
            <p
                v-if="nursery?.phone"
                class="mt-1 text-sm text-stone-600"
            >Call: <a
                    :href="`tel:${nursery.phone}`"
                    class="font-semibold text-emerald-800"
                >{{ nursery.phone }}</a></p>
            <p class="mt-2 text-xs text-stone-500">Fresh plants · Budwood sticks · Seedha nursery se booking</p>
        </footer>

        <div
            v-if="lightboxItem"
            class="fixed inset-0 z-50 grid place-items-center bg-black/80 p-4"
            role="dialog"
            aria-modal="true"
            :aria-label="`${lightboxItem.variety.name} photo`"
            @click.self="closeLightbox"
        >
            <button
                type="button"
                class="absolute right-4 top-4 grid size-11 place-items-center rounded-full bg-white/15 text-2xl leading-none text-white"
                aria-label="Photo band karein"
                autofocus
                @click="closeLightbox"
            ><span aria-hidden="true">×</span></button>
            <figure class="max-h-full">
                <img
                    :src="lightboxItem.image_url || ''"
                    :alt="`${lightboxItem.variety.name} ${lightboxItem.type === 'plant' ? 'plant' : 'budwood'} photo`"
                    class="max-h-[78vh] w-auto rounded-2xl object-contain"
                    @error="markImageBroken(lightboxItem); closeLightbox()"
                >
                <figcaption class="mt-3 text-center text-sm font-bold text-white">{{ lightboxItem.variety.name }} · {{ lightboxItem.type === 'plant' ? 'Plant' : 'Budwood' }} · ₹{{ formatInr(lightboxItem.price) }}</figcaption>
            </figure>
        </div>

        <div
            v-if="cartOpen"
            class="fixed inset-0 z-50 flex justify-end bg-stone-950/50 backdrop-blur-xs"
            role="dialog"
            aria-modal="true"
            aria-label="Shopping cart and checkout"
            @click.self="closeCartDrawer"
        >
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
                        <p class="text-xs text-stone-600">
                            {{ customerUser ? `${customerUser.name} · ${customerUser.phone ?? customerUser.email}` : nursery?.name }}
                        </p>
                    </div>
                    <button
                        type="button"
                        class="grid size-10 place-items-center rounded-xl border border-stone-300 text-xl font-bold text-stone-700"
                        aria-label="Close cart"
                        @click="closeCartDrawer"
                    >×</button>
                </header>

                <div class="flex-1 overflow-y-auto px-5 py-4">
                    <div
                        v-if="cartError"
                        class="mb-4 rounded-xl border border-red-200 bg-red-50 px-3.5 py-3 text-sm font-semibold text-red-900"
                        role="alert"
                    >{{ cartError }}</div>

                    <template v-if="drawerView === 'cart'">
                        <div
                            v-if="!cart || cart.items.length === 0"
                            class="grid justify-items-center gap-3 py-14 text-center"
                        >
                            <span class="grid size-16 place-items-center rounded-full bg-emerald-50 text-3xl" aria-hidden="true">🛒</span>
                            <div>
                                <p class="font-bold text-stone-900">Aapka cart abhi khali hai</p>
                                <p class="mt-1 text-sm text-stone-600">Catalogue se plants ya budwood add karein.</p>
                            </div>
                        </div>
                        <ul v-else class="grid gap-3">
                            <li
                                v-for="entry in cart.items"
                                :key="entry.id"
                                class="grid gap-2.5 rounded-2xl border p-3.5"
                                :class="entry.is_available ? 'border-stone-200 bg-white' : 'border-red-300 bg-red-50/50'"
                            >
                                <div class="flex items-start justify-between gap-3">
                                    <div>
                                        <p class="font-bold text-stone-950">{{ entry.variety_name }}</p>
                                        <p class="text-xs text-stone-600 capitalize">
                                            {{ entry.fruit_type }} · {{ entry.type === 'plant' ? `${entry.age_label} plant` : 'Budwood stick' }}
                                        </p>
                                        <p class="mt-1 text-xs font-semibold text-emerald-900">₹{{ formatInr(entry.unit_price) }} / {{ entry.unit }}</p>
                                    </div>
                                    <button
                                        type="button"
                                        :disabled="cartBusy"
                                        class="text-xs font-bold text-red-700 underline"
                                        @click="removeCartItem(entry)"
                                    >Remove</button>
                                </div>
                                <p
                                    v-if="!entry.is_available"
                                    class="text-xs font-semibold text-red-800"
                                >Available stock sirf {{ entry.available_stock }} hai. Quantity kam karein ya remove karein.</p>
                                <div class="flex items-center justify-between gap-3 pt-1">
                                    <div class="flex items-center gap-1 rounded-xl border border-stone-300 p-1">
                                        <button
                                            type="button"
                                            :disabled="cartBusy"
                                            class="grid size-8 place-items-center rounded-lg bg-stone-100 font-bold"
                                            aria-label="Decrease quantity"
                                            @click="updateCartQuantity(entry, entry.quantity - 1)"
                                        >−</button>
                                        <span class="min-w-8 text-center text-sm font-bold">{{ entry.quantity }}</span>
                                        <button
                                            type="button"
                                            :disabled="cartBusy || entry.quantity >= entry.available_stock"
                                            class="grid size-8 place-items-center rounded-lg bg-stone-100 font-bold disabled:opacity-40"
                                            aria-label="Increase quantity"
                                            @click="updateCartQuantity(entry, entry.quantity + 1)"
                                        >+</button>
                                    </div>
                                    <p class="font-extrabold text-stone-950">₹{{ formatInr(entry.line_total) }}</p>
                                </div>
                            </li>
                        </ul>
                    </template>

                    <div
                        v-else-if="drawerView === 'auth'"
                        class="grid gap-4"
                    >
                        <p class="rounded-xl bg-emerald-50 px-3.5 py-2.5 text-xs font-semibold text-emerald-950">
                            {{ pendingAuthAction === 'checkout' ? 'Order place karne ke liye apne customer account se sign in karein ya naya account banayein. Aapka cart safe rahega!' : 'Apne orders dekhne ke liye sign in karein.' }}
                        </p>
                        <div class="grid grid-cols-2 gap-1 rounded-xl bg-stone-100 p-1">
                            <button
                                type="button"
                                class="min-h-10 rounded-lg text-sm font-bold transition"
                                :class="authMode === 'login' ? 'bg-white text-emerald-950 shadow-sm' : 'text-stone-600'"
                                @click="authMode = 'login'; cartError = ''"
                            >Sign In</button>
                            <button
                                type="button"
                                class="min-h-10 rounded-lg text-sm font-bold transition"
                                :class="authMode === 'register' ? 'bg-white text-emerald-950 shadow-sm' : 'text-stone-600'"
                                @click="authMode = 'register'; cartError = ''"
                            >Create Account</button>
                        </div>

                        <form
                            v-if="authMode === 'login'"
                            id="customer-login-form"
                            class="grid gap-3"
                            @submit.prevent="loginCustomer"
                        >
                            <label class="grid gap-1 text-xs font-bold text-stone-800">
                                Phone number ya Email *
                                <input
                                    v-model="loginForm.login"
                                    type="text"
                                    required
                                    autocomplete="username"
                                    placeholder="10 digit phone ya email"
                                    class="min-h-11 rounded-xl border border-stone-300 px-3 text-base font-normal"
                                >
                            </label>
                            <label class="grid gap-1 text-xs font-bold text-stone-800">
                                Password *
                                <input
                                    v-model="loginForm.password"
                                    type="password"
                                    required
                                    autocomplete="current-password"
                                    class="min-h-11 rounded-xl border border-stone-300 px-3 text-base font-normal"
                                >
                            </label>
                        </form>

                        <form
                            v-else
                            id="customer-register-form"
                            class="grid gap-3"
                            @submit.prevent="registerCustomer"
                        >
                            <label class="grid gap-1 text-xs font-bold text-stone-800">
                                Poora naam *
                                <input
                                    v-model="registerForm.name"
                                    type="text"
                                    required
                                    maxlength="255"
                                    placeholder="Jaise: Ramesh Thakur"
                                    class="min-h-11 rounded-xl border border-stone-300 px-3 text-base font-normal"
                                >
                            </label>
                            <label class="grid gap-1 text-xs font-bold text-stone-800">
                                Phone number *
                                <input
                                    v-model="registerForm.phone"
                                    type="tel"
                                    required
                                    maxlength="30"
                                    placeholder="10 digit mobile number"
                                    class="min-h-11 rounded-xl border border-stone-300 px-3 text-base font-normal"
                                >
                            </label>
                            <label class="grid gap-1 text-xs font-bold text-stone-800">
                                Email (optional)
                                <input
                                    v-model="registerForm.email"
                                    type="email"
                                    maxlength="255"
                                    placeholder="name@example.com"
                                    class="min-h-11 rounded-xl border border-stone-300 px-3 text-base font-normal"
                                >
                            </label>
                            <label class="grid gap-1 text-xs font-bold text-stone-800">
                                Password (min 6 characters) *
                                <input
                                    v-model="registerForm.password"
                                    type="password"
                                    required
                                    minlength="6"
                                    autocomplete="new-password"
                                    class="min-h-11 rounded-xl border border-stone-300 px-3 text-base font-normal"
                                >
                            </label>
                            <label class="grid gap-1 text-xs font-bold text-stone-800">
                                Confirm password *
                                <input
                                    v-model="registerForm.password_confirmation"
                                    type="password"
                                    required
                                    minlength="6"
                                    autocomplete="new-password"
                                    class="min-h-11 rounded-xl border border-stone-300 px-3 text-base font-normal"
                                >
                            </label>
                        </form>
                    </div>

                    <form
                        v-else-if="drawerView === 'checkout'"
                        id="public-checkout-form"
                        class="grid gap-4"
                        @submit.prevent="submitCheckout"
                    >
                        <label class="grid gap-1 text-xs font-bold text-stone-800">
                            Aapka naam *
                            <input
                                v-model="checkoutForm.customer_name"
                                type="text"
                                required
                                maxlength="255"
                                placeholder="Jaise: Ramesh Thakur"
                                class="min-h-11 rounded-xl border border-stone-300 px-3 text-base font-normal"
                            >
                        </label>
                        <label class="grid gap-1 text-xs font-bold text-stone-800">
                            Phone / WhatsApp number *
                            <input
                                v-model="checkoutForm.customer_phone"
                                type="tel"
                                required
                                maxlength="30"
                                placeholder="10 digit mobile number"
                                class="min-h-11 rounded-xl border border-stone-300 px-3 text-base font-normal"
                            >
                        </label>

                        <div class="grid gap-2">
                            <p class="text-xs font-bold text-stone-800">Order kaise lena hai? *</p>
                            <div class="grid gap-2 sm:grid-cols-2">
                                <button
                                    v-if="nursery?.pickup_enabled"
                                    type="button"
                                    class="grid gap-0.5 rounded-xl border p-3 text-left transition"
                                    :class="checkoutForm.fulfillment_type === 'pickup' ? 'border-emerald-800 bg-emerald-50' : 'border-stone-300 bg-white'"
                                    @click="checkoutForm.fulfillment_type = 'pickup'"
                                >
                                    <span class="text-sm font-bold text-stone-950">Self-Pickup</span>
                                    <span class="text-xs text-stone-600">Nursery se lena · Free</span>
                                </button>
                                <button
                                    v-if="nursery?.delivery_enabled"
                                    type="button"
                                    class="grid gap-0.5 rounded-xl border p-3 text-left transition"
                                    :class="checkoutForm.fulfillment_type === 'delivery' ? 'border-emerald-800 bg-emerald-50' : 'border-stone-300 bg-white'"
                                    @click="checkoutForm.fulfillment_type = 'delivery'"
                                >
                                    <span class="text-sm font-bold text-stone-950">Home Delivery</span>
                                    <span class="text-xs text-stone-600">{{ Number(nursery.delivery_fee) > 0 ? `₹${formatInr(nursery.delivery_fee)} delivery fee` : 'Free delivery' }}</span>
                                </button>
                            </div>
                        </div>

                        <label
                            v-if="checkoutForm.fulfillment_type === 'delivery'"
                            class="grid gap-1 text-xs font-bold text-stone-800"
                        >
                            Delivery address *
                            <textarea
                                v-model="checkoutForm.shipping_address"
                                rows="3"
                                required
                                maxlength="1000"
                                placeholder="Gaon/City, Tehsil, District, Pincode aur landmark"
                                class="rounded-xl border border-stone-300 px-3 py-2 text-base font-normal"
                            ></textarea>
                        </label>

                        <label class="grid gap-1 text-xs font-bold text-stone-800">
                            Preferred date (optional)
                            <input
                                v-model="checkoutForm.expected_delivery_date"
                                type="date"
                                class="min-h-11 rounded-xl border border-stone-300 px-3 text-base font-normal"
                            >
                        </label>

                        <label class="grid gap-1 text-xs font-bold text-stone-800">
                            Notes (optional)
                            <textarea
                                v-model="checkoutForm.requirement_notes"
                                rows="2"
                                maxlength="2000"
                                placeholder="Koi special requirement"
                                class="rounded-xl border border-stone-300 px-3 py-2 text-base font-normal"
                            ></textarea>
                        </label>

                        <div class="grid gap-2">
                            <p class="text-xs font-bold text-stone-800">Payment Method *</p>
                            <div class="grid gap-2 sm:grid-cols-2">
                                <button
                                    v-if="nursery?.razorpay_enabled"
                                    type="button"
                                    class="grid gap-0.5 rounded-xl border p-3 text-left transition"
                                    :class="checkoutForm.payment_method === 'razorpay' ? 'border-emerald-800 bg-emerald-50' : 'border-stone-300 bg-white'"
                                    @click="checkoutForm.payment_method = 'razorpay'"
                                >
                                    <span class="text-sm font-bold text-stone-950">Pay Online</span>
                                    <span class="text-xs text-stone-600">UPI · Card · NetBanking</span>
                                </button>
                                <button
                                    v-if="nursery?.cod_enabled"
                                    type="button"
                                    class="grid gap-0.5 rounded-xl border p-3 text-left transition"
                                    :class="checkoutForm.payment_method === 'cod' ? 'border-emerald-800 bg-emerald-50' : 'border-stone-300 bg-white'"
                                    @click="checkoutForm.payment_method = 'cod'"
                                >
                                    <span class="text-sm font-bold text-stone-950">{{ checkoutForm.fulfillment_type === 'pickup' ? 'Pay at Nursery' : 'Cash on Delivery' }}</span>
                                    <span class="text-xs text-stone-600">Cash / UPI on delivery</span>
                                </button>
                            </div>
                        </div>

                        <div class="grid gap-1.5 rounded-2xl bg-emerald-50 p-4 text-sm">
                            <div class="flex justify-between text-stone-700">
                                <span>Items subtotal</span>
                                <span>₹{{ formatInr(cart?.subtotal ?? 0) }}</span>
                            </div>
                            <div class="flex justify-between text-stone-700">
                                <span>Delivery fee</span>
                                <span>{{ checkoutDeliveryFee > 0 ? `₹${formatInr(checkoutDeliveryFee)}` : 'Free' }}</span>
                            </div>
                            <div class="flex justify-between border-t border-emerald-200 pt-2 text-base font-extrabold text-emerald-950">
                                <span>Total payable</span>
                                <span>₹{{ formatInr(checkoutTotal) }}</span>
                            </div>
                        </div>
                    </form>

                    <div
                        v-else-if="drawerView === 'success' && placedOrder"
                        class="grid gap-4 py-4"
                    >
                        <div class="rounded-2xl p-5 text-center" :class="placedOrder.status === 'pending_payment' ? 'bg-amber-50' : 'bg-emerald-50'">
                            <span class="mx-auto grid size-14 place-items-center rounded-full text-2xl text-white" :class="placedOrder.status === 'pending_payment' ? 'bg-amber-600' : 'bg-emerald-800'" aria-hidden="true">{{ placedOrder.status === 'pending_payment' ? '⏳' : '✓' }}</span>
                            <h3 class="mt-3 text-xl font-extrabold" :class="placedOrder.status === 'pending_payment' ? 'text-amber-950' : 'text-emerald-950'">
                                {{ placedOrder.status === 'pending_payment' ? 'Payment Pending Hai' : 'Order Confirm Ho Gaya!' }}
                            </h3>
                            <p class="mt-1 text-sm text-stone-700">Order No: <b>{{ placedOrder.order_number }}</b></p>
                            <button
                                v-if="placedOrder.status === 'pending_payment'"
                                type="button"
                                :disabled="cartBusy"
                                class="mt-3 min-h-11 rounded-xl bg-emerald-800 px-5 text-sm font-bold text-white"
                                @click="retryPlacedOrderPayment"
                            >{{ cartBusy ? 'Opening Razorpay…' : 'Complete Online Payment' }}</button>
                        </div>
                        <div class="grid gap-2 rounded-2xl border border-stone-200 p-4 text-sm">
                            <p><b>Status:</b> <span class="capitalize">{{ placedOrder.status.replace('_', ' ') }}</span></p>
                            <p><b>Payment:</b> <span class="uppercase">{{ placedOrder.payment_method }}</span> · <span class="capitalize">{{ placedOrder.payment_status }}</span></p>
                            <p><b>Fulfillment:</b> {{ placedOrder.fulfillment_type === 'pickup' ? 'Self-Pickup from Nursery' : 'Home Delivery' }}</p>
                            <p v-if="placedOrder.shipping_address"><b>Address:</b> {{ placedOrder.shipping_address }}</p>
                            <p><b>Total:</b> ₹{{ formatInr(placedOrder.total) }}</p>
                        </div>
                        <ul v-if="placedOrder.lines?.length" class="grid gap-1.5 rounded-2xl border border-stone-200 p-4 text-sm text-stone-700">
                            <li v-for="line in placedOrder.lines" :key="line.id" class="flex justify-between gap-2">
                                <span>{{ line.item_description }} × {{ line.quantity }}</span>
                                <b>₹{{ formatInr(line.line_total) }}</b>
                            </li>
                        </ul>
                    </div>

                    <div
                        v-else-if="drawerView === 'orders'"
                        class="grid gap-3"
                    >
                        <div class="flex items-center justify-between rounded-xl bg-stone-50 px-3.5 py-2.5 text-xs">
                            <span class="text-stone-600">Signed in as <b>{{ customerUser?.name }}</b></span>
                            <button
                                type="button"
                                :disabled="cartBusy"
                                class="font-bold text-red-700 underline"
                                @click="logoutCustomer"
                            >Sign out</button>
                        </div>
                        <div v-if="ordersLoading" class="py-10 text-center text-sm text-stone-600">Orders load ho rahe hain…</div>
                        <div v-else-if="myOrders.length === 0" class="py-10 text-center text-sm text-stone-600">Abhi aapka koi order nahi hai.</div>
                        <ul v-else class="grid gap-3">
                            <li
                                v-for="order in myOrders"
                                :key="order.id"
                                class="grid gap-2 rounded-2xl border border-stone-200 p-3.5 text-sm"
                            >
                                <div class="flex items-start justify-between gap-2">
                                    <div>
                                        <p class="font-bold text-stone-950">{{ order.order_number ?? `#${order.id}` }}</p>
                                        <p class="text-xs text-stone-600">
                                            {{ order.nursery?.name ?? nursery?.name }} · {{ order.booking_date }}
                                        </p>
                                    </div>
                                    <span class="rounded-full bg-emerald-100 px-2.5 py-0.5 text-xs font-bold capitalize text-emerald-900">{{ order.status }}</span>
                                </div>
                                <ul v-if="order.lines?.length" class="grid gap-1 text-xs text-stone-600">
                                    <li v-for="line in order.lines" :key="line.id">
                                        {{ line.item_description }} × {{ line.quantity }}
                                    </li>
                                </ul>
                                <div class="flex items-center justify-between border-t border-stone-100 pt-2 text-xs">
                                    <span class="capitalize text-stone-600">
                                        {{ order.fulfillment_type === 'delivery' ? 'Home Delivery' : 'Self-Pickup' }} · {{ order.payment_status }}
                                    </span>
                                    <b class="text-sm text-stone-950">₹{{ formatInr(order.total) }}</b>
                                </div>
                            </li>
                        </ul>
                    </div>
                </div>

                <footer class="border-t border-stone-200 bg-stone-50 px-5 py-4">
                    <div v-if="drawerView === 'cart' && cart && cart.items.length > 0" class="grid gap-3">
                        <div class="flex items-center justify-between text-sm">
                            <span class="font-semibold text-stone-700">Subtotal ({{ cart.items_count }} items)</span>
                            <b class="text-lg font-extrabold text-stone-950">₹{{ formatInr(cart.subtotal) }}</b>
                        </div>
                        <button
                            type="button"
                            :disabled="cartBusy || cart.has_unavailable_items || !canOrderOnline"
                            class="min-h-12 w-full rounded-xl bg-emerald-800 px-5 font-bold text-white disabled:opacity-40"
                            @click="openCartDrawer('checkout')"
                        >{{ customerUser ? 'Proceed to checkout' : 'Sign in & Checkout' }}</button>
                    </div>
                    <div v-else-if="drawerView === 'auth'" class="flex gap-2">
                        <button
                            v-if="(cart?.items_count ?? 0) > 0"
                            type="button"
                            :disabled="cartBusy"
                            class="min-h-12 rounded-xl border border-stone-300 px-4 text-sm font-bold text-stone-800"
                            @click="openCartDrawer('cart')"
                        >Back</button>
                        <button
                            type="submit"
                            :form="authMode === 'login' ? 'customer-login-form' : 'customer-register-form'"
                            :disabled="cartBusy"
                            class="min-h-12 flex-1 rounded-xl bg-emerald-800 px-5 font-bold text-white disabled:opacity-50"
                        >{{ cartBusy ? 'Please wait…' : authMode === 'login' ? 'Sign in & Continue' : 'Create account & Continue' }}</button>
                    </div>
                    <div v-else-if="drawerView === 'checkout'" class="flex gap-2">
                        <button
                            type="button"
                            :disabled="cartBusy"
                            class="min-h-12 rounded-xl border border-stone-300 px-4 text-sm font-bold text-stone-800"
                            @click="openCartDrawer('cart')"
                        >Back</button>
                        <button
                            type="submit"
                            form="public-checkout-form"
                            :disabled="cartBusy"
                            class="min-h-12 flex-1 rounded-xl bg-emerald-800 px-5 font-bold text-white disabled:opacity-50"
                        >{{ cartBusy ? 'Placing order…' : `Place order · ₹${formatInr(checkoutTotal)}` }}</button>
                    </div>
                    <div v-else-if="drawerView === 'success'" class="grid grid-cols-2 gap-2">
                        <button
                            type="button"
                            class="min-h-12 rounded-xl border border-stone-300 px-4 text-sm font-bold text-stone-800"
                            @click="openCartDrawer('orders')"
                        >My Orders</button>
                        <button
                            type="button"
                            class="min-h-12 rounded-xl bg-emerald-800 px-4 text-sm font-bold text-white"
                            @click="closeCartDrawer"
                        >Keep shopping</button>
                    </div>
                    <button
                        v-else-if="drawerView === 'orders'"
                        type="button"
                        class="min-h-12 w-full rounded-xl bg-emerald-800 px-5 font-bold text-white"
                        @click="closeCartDrawer"
                    >Back to shop</button>
                </footer>
            </aside>
        </div>

        <button
            v-if="canOrderOnline && (cart?.items_count ?? 0) > 0"
            type="button"
            class="fixed inset-x-4 bottom-4 z-30 flex min-h-14 items-center justify-between rounded-2xl bg-emerald-800 px-5 font-bold text-white shadow-xl ring-4 ring-white sm:hidden"
            @click="openCartDrawer('cart')"
        >
            <span>🛒 {{ cart?.items_count }} item(s) in cart</span>
            <span>₹{{ formatInr(cart?.subtotal ?? 0) }} · View</span>
        </button>
        <a
            v-else-if="nursery?.phone"
            :href="`tel:${nursery.phone}`"
            class="fixed inset-x-4 bottom-4 z-30 flex min-h-14 items-center justify-center gap-2 rounded-2xl bg-emerald-800 px-5 font-bold text-white shadow-xl ring-4 ring-white sm:hidden"
        >Call {{ nursery.name }}<span aria-hidden="true">·</span>{{ nursery.phone }}</a>
    </main>
</template>
