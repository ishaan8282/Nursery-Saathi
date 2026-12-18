<script setup lang="ts">
    import { computed, onBeforeUnmount, onMounted, reactive, ref } from 'vue';

    interface ManagerUser { name: string; nursery?: { name: string; slug: string } | null }
interface Variety { id: number; fruit_type: string; name: string; is_active: boolean; nursery_is_active: boolean | null }
    interface Item {
        id: number; variety: Variety; type: 'plant' | 'budwood'; age_label: string | null; unit: 'plant' | 'stick';
        price: string; stock: number; reserved_stock: number; available_stock: number; pieces_per_bundle: number | null;
        bundle_price: string | null; available_months: number[] | null; is_active: boolean; image_url: string | null;
    }
    interface Customer { id: number; name: string; phone: string; village_city: string | null; address: string | null; notes: string | null; aadhaar_masked: string | null; bookings_count: number }
    interface BookingLine { id: number; item_description: string; quantity: number; rate: string; line_total: string }
    interface Payment { id: number; amount: string; paid_at: string; method: string; reference: string | null; notes: string | null }
    interface Booking {
        id: number; order_number: string | null; booking_date: string; expected_delivery_date: string | null; delivered_at: string | null;
        requirement_notes: string | null; status: 'new' | 'confirmed' | 'pending_payment' | 'delivered' | 'cancelled'; source: string;
        fulfillment_type: 'pickup' | 'delivery' | null; delivery_fee: string; discount_amount?: string; discount_type?: string | null; coupon_code?: string | null; shipping_address: string | null;
        payment_method: string | null; payment_status: string; total: string; paid: string; refunded?: string; due: string;
        customer: { id: number; name: string; phone: string }; lines: BookingLine[]; payments?: Payment[];
    }
    interface ReturnItemEntry {
        id: number; booking_line_id: number; item_description: string; ordered_quantity: number;
        quantity: number; restocked_qty: number; damaged_qty: number; line_refund_amount: string;
    }
    interface ReturnRequestEntry {
        id: number; return_number: string; status: 'requested' | 'approved' | 'rejected' | 'received' | 'refunded';
        reason: string; customer_notes: string | null; manager_notes: string | null;
        requested_refund_amount: string; refunded_amount: string;
        booking?: { id: number; order_number: string | null; total: string; payment_method: string | null; payment_status: string; paid: string; refunded: string };
        customer?: { id: number; name: string; phone: string };
        items: ReturnItemEntry[];
    }
    interface StoreSettings {
        online_orders_enabled: boolean; cod_enabled: boolean; pickup_enabled: boolean; delivery_enabled: boolean;
        delivery_fee: string; razorpay_enabled: boolean; razorpay_key_id: string | null;
        has_razorpay_key_secret: boolean; has_razorpay_webhook_secret: boolean; webhook_url?: string;
        welcome_discount_enabled?: boolean; welcome_discount_percent?: string;
        welcome_discount_max_amount?: string | null; welcome_discount_min_order?: string;
    }
    interface CouponEntry {
        id: number; code: string; title: string | null; discount_type: 'percent' | 'fixed';
        discount_value: string; max_discount_amount: string | null; min_order_amount: string;
        usage_limit: number | null; per_user_limit: number | null; used_count: number;
        starts_at: string | null; expires_at: string | null; is_active: boolean; offer_label: string;
    }
    interface Page<T> { data: T[]; links: { next: string | null; prev: string | null }; meta: { current_page: number; last_page: number; total: number } }
    interface Report {
        data: {
            summary: { bookings_count: number; sales_revenue: string; payments_received: string; pending_dues: string };
            monthly_bookings: { month: string; bookings_count: number }[];
            top_products: { item_description: string; quantity_sold: number; sales_total: string }[];
            low_stock: Item[];
            sales: Booking[];
        };
        meta: { current_page: number; last_page: number; total: number };
    }

    const props = defineProps<{ user: ManagerUser }>();
    const emit = defineEmits<{ logout: [] }>();
    const currentPath = ref(window.location.pathname);
    const section = computed(() => currentPath.value.match(/^\/app\/manager(?:\/([^/]+))?/)?.[1] ?? 'stock');
    const menuItems = [
        { key: 'stock', label: 'Stock & rates', icon: '📦', href: '/app/manager/stock' },
        { key: 'varieties', label: 'Varieties', icon: '🌱', href: '/app/manager/varieties' },
        { key: 'customers', label: 'Customers', icon: '👥', href: '/app/manager/customers' },
        { key: 'bookings', label: 'Bookings', icon: '🧾', href: '/app/manager/bookings' },
        { key: 'returns', label: 'Returns & Refunds', icon: '↩️', href: '/app/manager/returns' },
        { key: 'reports', label: 'Sales reports', icon: '📊', href: '/app/manager/reports' },
        { key: 'settings', label: 'Store settings', icon: '🛒', href: '/app/manager/settings' },
    ];
    const monthOptions = [
        { value: 1, label: 'Jan' }, { value: 2, label: 'Feb' }, { value: 3, label: 'Mar' }, { value: 4, label: 'Apr' },
        { value: 5, label: 'May' }, { value: 6, label: 'Jun' }, { value: 7, label: 'Jul' }, { value: 8, label: 'Aug' },
        { value: 9, label: 'Sep' }, { value: 10, label: 'Oct' }, { value: 11, label: 'Nov' }, { value: 12, label: 'Dec' },
    ];
    const varietyStatusOptions: { value: 'all' | 'enabled' | 'disabled'; label: string }[] = [
        { value: 'all', label: 'All' },
        { value: 'enabled', label: 'Enabled' },
        { value: 'disabled', label: 'Disabled' },
    ];
    const loading = ref(false);
    const saving = ref(false);
    const stockFormOpen = ref(false);
    const bookingFormOpen = ref(false);
    const errorMessage = ref('');
    const successMessage = ref('');
    const varieties = ref<Variety[]>([]);
    const fruitTypes = ref<string[]>([]);
    const items = ref<Item[]>([]);
    const itemTotal = ref(0);
    const itemPage = ref(1);
    const itemLastPage = ref(1);
    const itemTypeFilter = ref<'all' | 'plant' | 'budwood'>('all');
    const itemSearch = ref('');
    const varietySearch = ref('');
    const varietyFruitFilter = ref('all');
    const varietyStatusFilter = ref<'all' | 'enabled' | 'disabled'>('all');
    const varietyListLoading = ref(false);
    const showVarietyForm = ref(false);
    const varietyPage = ref(1);
    const varietyLastPage = ref(1);
    const varietyTotal = ref(0);
    const itemForm = reactive({ variety_id: 0, type: 'plant' as 'plant' | 'budwood', age_from: 1, age_to: null as number | null, price: 100, stock: 0, pieces_per_bundle: null as number | null, available_months: [] as number[], image: null as File | null });
    const itemImagePreview = ref('');
    const itemImageInput = ref<HTMLInputElement | null>(null);
    const varietyForm = reactive({ fruit_type: 'apple', name: '' });
    const newFruitType = ref('');
    const editingItemId = ref<number | null>(null);
    const itemEditForm = reactive({ price: 0, stock: 0, is_active: true, pieces_per_bundle: null as number | null, available_months: [] as number[] });
    const itemEditImage = ref<File | null>(null);
    const itemEditImagePreview = ref('');
    const itemEditImageInput = ref<HTMLInputElement | null>(null);
    const removeItemImage = ref(false);
    const brokenImageIds = ref<Set<number>>(new Set());
    const editPhotoBroken = ref(false);
    const customers = ref<Customer[]>([]);
    const customerTotal = ref(0);
    const customerPage = ref(1);
    const customerLastPage = ref(1);
    const customerSearch = ref('');
    const customerFormOpen = ref(false);
    const customerForm = reactive({ name: '', phone: '', village_city: '', address: '', notes: '', aadhaar: '' });
    const customerDetail = ref<Customer & { bookings?: Booking[] } | null>(null);
    const customerDetailLoading = ref(false);
    const customerDetailError = ref('');
    const bookingItems = ref<Item[]>([]);
    const bookingCustomerSearch = ref('');
    const customerMatches = ref<Customer[]>([]);
    const selectedCustomer = ref<Customer | null>(null);
    const newBookingCustomer = ref(false);
    const bookingCustomerForm = reactive({ name: '', phone: '', village_city: '', address: '', notes: '', aadhaar: '' });
    const bookingLines = ref([{ nursery_item_id: 0, quantity: 1 }]);
    const bookingForm = reactive({ booking_date: new Date().toISOString().slice(0, 10), expected_delivery_date: '', requirement_notes: '' });
    const bookings = ref<Booking[]>([]);
    const bookingTotal = ref(0);
    const bookingPage = ref(1);
    const bookingLastPage = ref(1);
    const bookingStatusFilter = ref('all');
    const bookingSearch = ref('');
    const paymentBookingId = ref<number | null>(null);
    const paymentForm = reactive({ amount: 0, paid_at: new Date().toISOString().slice(0, 10), method: 'cash', reference: '', notes: '' });
    const report = ref<Report | null>(null);
    const reportFrom = ref(new Date(new Date().getFullYear(), new Date().getMonth(), 1).toISOString().slice(0, 10));
    const reportTo = ref(new Date().toISOString().slice(0, 10));
    const reportPage = ref(1);
    const returnRequests = ref<ReturnRequestEntry[]>([]);
    const returnsStatusFilter = ref('all');
    const receivingReturnId = ref<number | null>(null);
    const receiveForm = reactive({ manager_notes: '', items: {} as Record<number, { restocked_qty: number; damaged_qty: number }> });
    const refundingReturnId = ref<number | null>(null);
    const refundReturnForm = reactive({ amount: 0, method: 'razorpay' as 'razorpay' | 'cash' | 'upi' | 'bank_transfer' | 'other', reference: '', notes: '' });
    const refundBookingId = ref<number | null>(null);
    const refundBookingForm = reactive({ amount: 0, method: 'razorpay' as 'razorpay' | 'cash' | 'upi' | 'bank_transfer' | 'other', reference: '', notes: '' });
    const storeSettingsLoaded = ref(false);
    const storeSettingsForm = reactive({
        online_orders_enabled: true,
        cod_enabled: true,
        pickup_enabled: true,
        delivery_enabled: true,
        delivery_fee: 0,
        razorpay_enabled: false,
        razorpay_key_id: '',
        razorpay_key_secret: '',
        razorpay_webhook_secret: '',
        has_razorpay_key_secret: false,
        has_razorpay_webhook_secret: false,
        webhook_url: '',
        welcome_discount_enabled: false,
        welcome_discount_percent: 10,
        welcome_discount_max_amount: 200 as number | null,
        welcome_discount_min_order: 0,
    });
    const coupons = ref<CouponEntry[]>([]);
    const couponFormOpen = ref(false);
    const editingCouponId = ref<number | null>(null);
    const couponForm = reactive({
        code: '',
        title: '',
        discount_type: 'percent' as 'percent' | 'fixed',
        discount_value: 10,
        max_discount_amount: 200 as number | null,
        min_order_amount: 0,
        usage_limit: null as number | null,
        per_user_limit: 1 as number | null,
        expires_at: '',
        is_active: true,
    });
    let searchTimer: ReturnType<typeof setTimeout> | undefined;
    let latestLoad = 0;
    let sectionLoadId = 0;
    let customerDetailRequestId = 0;
    let varietyRequestId = 0;

    const bookingEstimate = computed(() => bookingLines.value.reduce((total, line) => {
        const item = bookingItems.value.find((entry) => entry.id === line.nursery_item_id);

        return total + (item ? Number(item.price) * line.quantity : 0);
    }, 0));
    const bookingFormValid = computed(() => selectedCustomer.value !== null
        && bookingLines.value.length > 0
        && bookingLines.value.every((line, index) => line.nursery_item_id > 0
            && Number.isInteger(line.quantity)
            && line.quantity > 0
            && bookingLineWarning(index) === ''));
    const hasActiveVarietyFilters = computed(() => varietySearch.value.trim() !== ''
        || varietyFruitFilter.value !== 'all'
        || varietyStatusFilter.value !== 'all');
    const reportExportUrl = computed(() => `/api/reports/sales/export?from=${encodeURIComponent(reportFrom.value)}&to=${encodeURIComponent(reportTo.value)}`);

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
            const isMultipart = options.body instanceof FormData;
            if (!isMultipart) headers.set('Content-Type', 'application/json');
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
        window.setTimeout(() => { if (successMessage.value === message) successMessage.value = ''; }, 5000);
    }

    function formatInr(value: string | number): string {
        return new Intl.NumberFormat('en-IN', { maximumFractionDigits: 2 }).format(Number(value));
    }

    function hasWorkingImage(item: Item): boolean {
        return item.image_url !== null && !brokenImageIds.value.has(item.id);
    }

    function markImageBroken(itemId: number): void {
        brokenImageIds.value = new Set([...brokenImageIds.value, itemId]);
    }

    function bookingLineWarning(lineIndex: number): string {
        const line = bookingLines.value[lineIndex];
        const item = bookingItems.value.find((entry) => entry.id === line?.nursery_item_id);

        if (!line || !item || !Number.isInteger(line.quantity) || line.quantity < 1) return '';

        if (bookingLines.value.filter((entry) => entry.nursery_item_id === line.nursery_item_id).length > 1) {
            return 'Same item ko ek booking mein ek hi baar add karein.';
        }

        if (line.quantity > item.available_stock) {
            return `Is item ke sirf ${item.available_stock} available hain, quantity ${line.quantity} hai. Quantity kam karein.`;
        }

        return '';
    }

    function bookingItemForLine(lineIndex: number): Item | undefined {
        const itemId = bookingLines.value[lineIndex]?.nursery_item_id;

        return bookingItems.value.find((item) => item.id === itemId);
    }

    function setItemImage(event: Event, forEditing = false): void {
        const input = event.target as HTMLInputElement;
        const image = input.files?.[0] ?? null;
        const preview = forEditing ? itemEditImagePreview : itemImagePreview;
        const previousPreview = preview.value;

        if (previousPreview) URL.revokeObjectURL(previousPreview);

        if (forEditing) itemEditImage.value = image;
        else itemForm.image = image;

        preview.value = image ? URL.createObjectURL(image) : '';
        if (forEditing) removeItemImage.value = false;
        if (forEditing) editPhotoBroken.value = false;
    }

    async function loadVarieties(page = 1, perPage = 30, applyFilters = true): Promise<void> {
        const requestId = ++varietyRequestId;
        const query = new URLSearchParams({ page: String(page), per_page: String(perPage) });
        if (applyFilters && varietySearch.value.trim()) query.set('search', varietySearch.value.trim());
        if (applyFilters && varietyFruitFilter.value !== 'all') query.set('fruit_type', varietyFruitFilter.value);
        if (applyFilters && varietyStatusFilter.value !== 'all') query.set('nursery_status', varietyStatusFilter.value);

        if (applyFilters && section.value === 'varieties') {
            varietyListLoading.value = true;
            errorMessage.value = '';
        }

        try {
            const result = await request<Page<Variety>>(`/api/varieties?${query.toString()}`);
            if (requestId !== varietyRequestId) return;

            varieties.value = result.data;
            varietyPage.value = result.meta.current_page;
            varietyLastPage.value = result.meta.last_page;
            varietyTotal.value = result.meta.total;
            if (!itemForm.variety_id && varieties.value.length > 0) itemForm.variety_id = varieties.value[0].id;
        } catch (error) {
            if (requestId === varietyRequestId) errorMessage.value = error instanceof Error ? error.message : 'Varieties load nahi hui.';
        } finally {
            if (requestId === varietyRequestId) varietyListLoading.value = false;
        }
    }

    async function loadFruitTypes(): Promise<void> {
        const result = await request<{ data: string[] }>('/api/fruit-types');
        fruitTypes.value = result.data;

        if (!fruitTypes.value.includes(varietyForm.fruit_type)) {
            varietyForm.fruit_type = fruitTypes.value[0] ?? '__new__';
        }
    }

    async function loadItems(page = itemPage.value): Promise<void> {
        const requestId = ++latestLoad;
        loading.value = true;
        errorMessage.value = '';
        try {
            const query = new URLSearchParams({ page: String(page), per_page: '10' });
            if (itemTypeFilter.value !== 'all') query.set('type', itemTypeFilter.value);
            if (itemSearch.value.trim()) query.set('search', itemSearch.value.trim());
            const result = await request<Page<Item>>(`/api/items?${query.toString()}`);
            if (requestId !== latestLoad) return;
            brokenImageIds.value = new Set();
            items.value = result.data;
            itemTotal.value = result.meta.total;
            itemPage.value = result.meta.current_page;
            itemLastPage.value = result.meta.last_page;
        } catch (error) {
            if (requestId === latestLoad) errorMessage.value = error instanceof Error ? error.message : 'Stock list load nahi hui.';
        } finally {
            if (requestId === latestLoad) loading.value = false;
        }
    }

    async function loadStockPage(): Promise<void> {
        await Promise.all([loadItems(), loadVarieties(1, 100, false)]);
    }

    function searchItems(): void {
        clearTimeout(searchTimer);
        searchTimer = setTimeout(() => { itemPage.value = 1; void loadItems(1); }, 300);
    }

    function setItemTypeFilter(filter: 'all' | 'plant' | 'budwood'): void {
        itemTypeFilter.value = filter;
        itemPage.value = 1;
        void loadItems(1);
    }

    function searchVarietyList(): void {
        clearTimeout(searchTimer);
        searchTimer = setTimeout(() => { void loadVarieties(1); }, 300);
    }

    function filterVarietiesByFruit(): void {
        void loadVarieties(1);
    }

    function filterVarietiesByStatus(status: 'all' | 'enabled' | 'disabled'): void {
        varietyStatusFilter.value = status;
        void loadVarieties(1);
    }

    function clearVarietyFilters(): void {
        clearTimeout(searchTimer);
        varietySearch.value = '';
        varietyFruitFilter.value = 'all';
        varietyStatusFilter.value = 'all';
        void loadVarieties(1);
    }

    function searchBookingList(): void {
        clearTimeout(searchTimer);
        searchTimer = setTimeout(() => { void loadBookings(1); }, 300);
    }

    async function saveItem(): Promise<void> {
        saving.value = true;
        errorMessage.value = '';
        try {
            const payload = new FormData();
            payload.append('variety_id', String(itemForm.variety_id));
            payload.append('type', itemForm.type);
            payload.append('price', String(itemForm.price));
            payload.append('stock', String(itemForm.stock));
            if (itemForm.type === 'plant') {
                payload.append('age_from', String(itemForm.age_from));
                if (itemForm.age_to !== null) payload.append('age_to', String(itemForm.age_to));
            } else {
                if (itemForm.pieces_per_bundle !== null) payload.append('pieces_per_bundle', String(itemForm.pieces_per_bundle));
                itemForm.available_months.forEach((month) => payload.append('available_months[]', String(month)));
            }
            if (itemForm.image) payload.append('image', itemForm.image);
            await request('/api/items', { method: 'POST', body: payload });
            Object.assign(itemForm, { type: 'plant', age_from: 1, age_to: null, price: 100, stock: 0, pieces_per_bundle: null, available_months: [], image: null });
            if (itemImagePreview.value) URL.revokeObjectURL(itemImagePreview.value);
            itemImagePreview.value = '';
            if (itemImageInput.value) itemImageInput.value.value = '';
            stockFormOpen.value = false;
            itemPage.value = 1;
            showSuccess('Stock item add ho gaya hai.');
            await loadItems(1);
        } catch (error) {
            errorMessage.value = error instanceof Error ? error.message : 'Stock item save nahi hua.';
        } finally {
            saving.value = false;
        }
    }

    function editItem(item: Item): void {
        editingItemId.value = item.id;
        Object.assign(itemEditForm, { price: Number(item.price), stock: item.stock, is_active: item.is_active, pieces_per_bundle: item.pieces_per_bundle, available_months: item.available_months ?? [] });
        itemEditImage.value = null;
        removeItemImage.value = false;
        editPhotoBroken.value = false;
        if (itemEditImagePreview.value) URL.revokeObjectURL(itemEditImagePreview.value);
        itemEditImagePreview.value = '';
        if (itemEditImageInput.value) itemEditImageInput.value.value = '';
    }

    async function updateItem(item: Item): Promise<void> {
        saving.value = true;
        errorMessage.value = '';
        try {
            await request(`/api/items/${item.id}`, { method: 'PATCH', body: JSON.stringify(itemEditForm) });
            if (itemEditImage.value || removeItemImage.value) {
                const imagePayload = new FormData();
                if (itemEditImage.value) imagePayload.append('image', itemEditImage.value);
                else imagePayload.append('remove_image', '1');
                await request(`/api/items/${item.id}/image`, { method: 'POST', body: imagePayload });
            }
            if (itemEditImagePreview.value) URL.revokeObjectURL(itemEditImagePreview.value);
            itemEditImagePreview.value = '';
            editingItemId.value = null;
            showSuccess('Price aur stock update ho gaya hai.');
            await loadItems();
        } catch (error) {
            errorMessage.value = error instanceof Error ? error.message : 'Item update nahi hua.';
        } finally { saving.value = false; }
    }

    function removeEditingPhoto(): void {
        itemEditImage.value = null;
        if (itemEditImagePreview.value) URL.revokeObjectURL(itemEditImagePreview.value);
        itemEditImagePreview.value = '';
        if (itemEditImageInput.value) itemEditImageInput.value.value = '';
        removeItemImage.value = Boolean(items.value.find((item) => item.id === editingItemId.value)?.image_url);
    }

    function keepExistingPhoto(): void {
        removeItemImage.value = false;
    }

    async function toggleItem(item: Item): Promise<void> {
        const nextActive = !item.is_active;
        if (!window.confirm(`${item.variety.name} ko ${nextActive ? 'show' : 'hide'} karein?`)) return;
        try {
            await request(`/api/items/${item.id}`, { method: 'PATCH', body: JSON.stringify({ is_active: nextActive }) });
            await loadItems();
        } catch (error) { errorMessage.value = error instanceof Error ? error.message : 'Item status update nahi hua.'; }
    }

    async function deleteItem(item: Item): Promise<void> {
        if (!window.confirm(`${item.variety.name} ${item.age_label ?? 'budwood'} item delete karein?`)) return;
        try {
            await request(`/api/items/${item.id}`, { method: 'DELETE' });
            showSuccess('Item delete ho gaya hai.');
            await loadItems();
        } catch (error) { errorMessage.value = error instanceof Error ? error.message : 'Item delete nahi hua.'; }
    }

    async function saveVariety(): Promise<void> {
        saving.value = true;
        errorMessage.value = '';
        try {
            const fruitType = varietyForm.fruit_type === '__new__' ? newFruitType.value.trim() : varietyForm.fruit_type;
            await request('/api/varieties', { method: 'POST', body: JSON.stringify({ ...varietyForm, fruit_type: fruitType }) });
            varietyForm.name = '';
            newFruitType.value = '';
            showSuccess('Variety master mein add ho gayi. Ab is variety ka stock item bana sakte hain.');
            await Promise.all([loadVarieties(1), loadFruitTypes()]);
        } catch (error) { errorMessage.value = error instanceof Error ? error.message : 'Variety add nahi hui.'; }
        finally { saving.value = false; }
    }

    async function setVarietyActive(variety: Variety): Promise<void> {
        const nextActive = variety.nursery_is_active === false;
        saving.value = true;
        errorMessage.value = '';
        try {
            await request(`/api/my/varieties/${variety.id}`, {
                method: 'PATCH',
                body: JSON.stringify({ is_active: nextActive }),
            });
            showSuccess(`${variety.name} ${nextActive ? 'aapki nursery mein enabled' : 'aapki nursery mein disabled'} hai.`);
            await loadVarieties(1);
        } catch (error) {
            errorMessage.value = error instanceof Error ? error.message : 'Variety status update nahi hua.';
        } finally {
            saving.value = false;
        }
    }

    async function loadCustomers(page = customerPage.value): Promise<void> {
        loading.value = true;
        errorMessage.value = '';
        try {
            const query = new URLSearchParams({ page: String(page), per_page: '10' });
            if (customerSearch.value.trim()) query.set('search', customerSearch.value.trim());
            const result = await request<Page<Customer>>(`/api/customers?${query.toString()}`);
            customers.value = result.data;
            customerPage.value = result.meta.current_page;
            customerLastPage.value = result.meta.last_page;
            customerTotal.value = result.meta.total;
        } catch (error) { errorMessage.value = error instanceof Error ? error.message : 'Customers load nahi hue.'; }
        finally { loading.value = false; }
    }

    function searchCustomers(): void {
        clearTimeout(searchTimer);
        searchTimer = setTimeout(() => { customerPage.value = 1; void loadCustomers(1); }, 300);
    }

    async function createCustomer(form: typeof customerForm | typeof bookingCustomerForm): Promise<Customer | null> {
        saving.value = true;
        errorMessage.value = '';
        try {
            const result = await request<{ data: Customer }>('/api/customers', { method: 'POST', body: JSON.stringify(form) });
            showSuccess('Customer save ho gaya hai.');
            if (section.value === 'customers') {
                Object.assign(customerForm, { name: '', phone: '', village_city: '', address: '', notes: '', aadhaar: '' });
                customerFormOpen.value = false;
                await loadCustomers(1);
            }
            return result.data;
        } catch (error) {
            errorMessage.value = error instanceof Error ? error.message : 'Customer save nahi hua.';
            return null;
        } finally { saving.value = false; }
    }

    async function showCustomer(customer: Customer): Promise<void> {
        const requestId = ++customerDetailRequestId;
        customerDetail.value = { ...customer, bookings: [] };
        customerDetailLoading.value = true;
        customerDetailError.value = '';

        try {
            const result = await request<{ data: Customer & { bookings?: Booking[] } }>(`/api/customers/${customer.id}`);
            if (requestId === customerDetailRequestId) customerDetail.value = result.data;
        } catch (error) {
            if (requestId === customerDetailRequestId) {
                customerDetailError.value = error instanceof Error ? error.message : 'Customer details load nahi hue.';
            }
        } finally {
            if (requestId === customerDetailRequestId) customerDetailLoading.value = false;
        }
    }

    function closeCustomerHistory(): void {
        customerDetailRequestId++;
        customerDetail.value = null;
        customerDetailLoading.value = false;
        customerDetailError.value = '';
    }

    function retryCustomerHistory(): void {
        if (customerDetail.value) void showCustomer(customerDetail.value);
    }

    async function loadBookingChoices(): Promise<void> {
        const [itemResult, varietyResult] = await Promise.all([
            request<Page<Item>>('/api/items?per_page=100&is_active=true'),
            request<Page<Variety>>('/api/varieties?per_page=100'),
        ]);
        bookingItems.value = itemResult.data.filter((item) => item.available_stock > 0);
        varieties.value = varietyResult.data;
    }

    function searchBookingCustomers(): void {
        clearTimeout(searchTimer);
        searchTimer = setTimeout(async () => {
            if (bookingCustomerSearch.value.trim().length < 2) { customerMatches.value = []; return; }
            try {
                const query = new URLSearchParams({ search: bookingCustomerSearch.value.trim(), per_page: '10' });
                const result = await request<Page<Customer>>(`/api/customers?${query.toString()}`);
                customerMatches.value = result.data;
            } catch (error) { errorMessage.value = error instanceof Error ? error.message : 'Customer search nahi hui.'; }
        }, 250);
    }

    function selectCustomer(customer: Customer): void {
        selectedCustomer.value = customer;
        bookingCustomerSearch.value = `${customer.name} · ${customer.phone}`;
        customerMatches.value = [];
        newBookingCustomer.value = false;
    }

    async function saveNewBookingCustomer(): Promise<void> {
        const customer = await createCustomer(bookingCustomerForm);
        if (!customer) return;
        selectedCustomer.value = customer;
        bookingCustomerSearch.value = `${customer.name} · ${customer.phone}`;
        newBookingCustomer.value = false;
        Object.assign(bookingCustomerForm, { name: '', phone: '', village_city: '', address: '', notes: '', aadhaar: '' });
    }

    function addBookingLine(): void { bookingLines.value.push({ nursery_item_id: 0, quantity: 1 }); }
    function removeBookingLine(index: number): void { if (bookingLines.value.length > 1) bookingLines.value.splice(index, 1); }

    async function loadBookings(page = bookingPage.value): Promise<void> {
        loading.value = true;
        errorMessage.value = '';
        try {
            const query = new URLSearchParams({ page: String(page), per_page: '10' });
            if (bookingStatusFilter.value !== 'all') query.set('status', bookingStatusFilter.value);
            if (bookingSearch.value.trim()) query.set('search', bookingSearch.value.trim());
            const result = await request<Page<Booking>>(`/api/bookings?${query.toString()}`);
            bookings.value = result.data;
            bookingPage.value = result.meta.current_page;
            bookingLastPage.value = result.meta.last_page;
            bookingTotal.value = result.meta.total;
        } catch (error) { errorMessage.value = error instanceof Error ? error.message : 'Bookings load nahi hui.'; }
        finally { loading.value = false; }
    }

    async function saveBooking(): Promise<void> {
        if (!selectedCustomer.value) { errorMessage.value = 'Pehle customer select ya add karein.'; return; }
        saving.value = true;
        errorMessage.value = '';
        try {
            await request('/api/bookings', {
                method: 'POST',
                body: JSON.stringify({
                    customer_id: selectedCustomer.value.id,
                    booking_date: bookingForm.booking_date,
                    expected_delivery_date: bookingForm.expected_delivery_date || null,
                    requirement_notes: bookingForm.requirement_notes || null,
                    lines: bookingLines.value,
                }),
            });
            selectedCustomer.value = null;
            bookingCustomerSearch.value = '';
            Object.assign(bookingForm, { booking_date: new Date().toISOString().slice(0, 10), expected_delivery_date: '', requirement_notes: '' });
            bookingLines.value = [{ nursery_item_id: 0, quantity: 1 }];
            bookingFormOpen.value = false;
            showSuccess('Booking save ho gayi. Confirm karne par stock reserve hoga.');
            await loadBookings(1);
        } catch (error) { errorMessage.value = error instanceof Error ? error.message : 'Booking save nahi hui.'; }
        finally { saving.value = false; }
    }

    async function updateBookingStatus(booking: Booking, status: 'confirmed' | 'delivered' | 'cancelled'): Promise<void> {
        const prompt = status === 'confirmed' ? 'Booking confirm karke stock reserve karein?' : status === 'delivered' ? 'Delivered mark karke stock deduct karein?' : 'Booking cancel karke reservation release karein?';
        if (!window.confirm(prompt)) return;
        saving.value = true;
        errorMessage.value = '';
        try {
            await request(`/api/bookings/${booking.id}/status`, { method: 'PATCH', body: JSON.stringify({ status }) });
            showSuccess(status === 'confirmed' ? 'Booking confirm hui; stock reserve ho gaya.' : status === 'delivered' ? 'Delivery save hui; stock update ho gaya.' : 'Booking cancel hui; stock reservation release ho gaya.');
            await loadBookings();
        } catch (error) { errorMessage.value = error instanceof Error ? error.message : 'Booking status update nahi hua.'; }
        finally { saving.value = false; }
    }

    function openPayment(booking: Booking): void {
        paymentBookingId.value = booking.id;
        paymentForm.amount = Number(booking.due);
        paymentForm.paid_at = new Date().toISOString().slice(0, 10);
        paymentForm.method = 'cash';
        paymentForm.reference = '';
        paymentForm.notes = '';
    }

    async function savePayment(): Promise<void> {
        if (paymentBookingId.value === null) return;
        saving.value = true;
        errorMessage.value = '';
        try {
            await request(`/api/bookings/${paymentBookingId.value}/payments`, { method: 'POST', body: JSON.stringify(paymentForm) });
            paymentBookingId.value = null;
            showSuccess('Payment entry save ho gayi.');
            await loadBookings();
        } catch (error) { errorMessage.value = error instanceof Error ? error.message : 'Payment save nahi hui.'; }
        finally { saving.value = false; }
    }

    async function loadReport(page = reportPage.value): Promise<void> {
        loading.value = true;
        errorMessage.value = '';
        try {
            const query = new URLSearchParams({ from: reportFrom.value, to: reportTo.value, page: String(page), per_page: '10' });
            report.value = await request<Report>(`/api/reports/sales?${query.toString()}`);
            reportPage.value = report.value.meta.current_page;
        } catch (error) { errorMessage.value = error instanceof Error ? error.message : 'Report load nahi hui.'; }
        finally { loading.value = false; }
    }

    async function loadStoreSettings(): Promise<void> {
        loading.value = true;
        errorMessage.value = '';
        try {
            const response = await request<{ data: StoreSettings }>('/api/store-settings');
            const s = response.data;
            storeSettingsForm.online_orders_enabled = s.online_orders_enabled;
            storeSettingsForm.cod_enabled = s.cod_enabled;
            storeSettingsForm.pickup_enabled = s.pickup_enabled;
            storeSettingsForm.delivery_enabled = s.delivery_enabled;
            storeSettingsForm.delivery_fee = Number(s.delivery_fee);
            storeSettingsForm.razorpay_enabled = s.razorpay_enabled;
            storeSettingsForm.razorpay_key_id = s.razorpay_key_id ?? '';
            storeSettingsForm.razorpay_key_secret = '';
            storeSettingsForm.razorpay_webhook_secret = '';
            storeSettingsForm.has_razorpay_key_secret = s.has_razorpay_key_secret;
            storeSettingsForm.has_razorpay_webhook_secret = s.has_razorpay_webhook_secret;
            storeSettingsForm.webhook_url = s.webhook_url ?? '';
            storeSettingsForm.welcome_discount_enabled = Boolean(s.welcome_discount_enabled);
            storeSettingsForm.welcome_discount_percent = Number(s.welcome_discount_percent ?? 10);
            storeSettingsForm.welcome_discount_max_amount = s.welcome_discount_max_amount !== null && s.welcome_discount_max_amount !== undefined ? Number(s.welcome_discount_max_amount) : null;
            storeSettingsForm.welcome_discount_min_order = Number(s.welcome_discount_min_order ?? 0);
            storeSettingsLoaded.value = true;
        } catch (error) {
            errorMessage.value = error instanceof Error ? error.message : 'Store settings load nahi hui.';
        } finally {
            loading.value = false;
        }
    }

    async function saveStoreSettings(): Promise<void> {
        saving.value = true;
        errorMessage.value = '';
        try {
            const response = await request<{ data: StoreSettings }>('/api/store-settings', {
                method: 'PATCH',
                body: JSON.stringify({
                    online_orders_enabled: storeSettingsForm.online_orders_enabled,
                    cod_enabled: storeSettingsForm.cod_enabled,
                    pickup_enabled: storeSettingsForm.pickup_enabled,
                    delivery_enabled: storeSettingsForm.delivery_enabled,
                    delivery_fee: storeSettingsForm.delivery_fee,
                    razorpay_enabled: storeSettingsForm.razorpay_enabled,
                    razorpay_key_id: storeSettingsForm.razorpay_key_id || null,
                    razorpay_key_secret: storeSettingsForm.razorpay_key_secret || null,
                    razorpay_webhook_secret: storeSettingsForm.razorpay_webhook_secret || null,
                    welcome_discount_enabled: storeSettingsForm.welcome_discount_enabled,
                    welcome_discount_percent: storeSettingsForm.welcome_discount_percent,
                    welcome_discount_max_amount: storeSettingsForm.welcome_discount_max_amount || null,
                    welcome_discount_min_order: storeSettingsForm.welcome_discount_min_order || 0,
                }),
            });
            storeSettingsForm.has_razorpay_key_secret = response.data.has_razorpay_key_secret;
            storeSettingsForm.has_razorpay_webhook_secret = response.data.has_razorpay_webhook_secret;
            storeSettingsForm.razorpay_key_secret = '';
            storeSettingsForm.razorpay_webhook_secret = '';
            showSuccess('Store settings save ho gayi.');
        } catch (error) {
            errorMessage.value = error instanceof Error ? error.message : 'Store settings save nahi hui.';
        } finally {
            saving.value = false;
        }
    }

    async function loadCoupons(): Promise<void> {
        try {
            const response = await request<{ data: CouponEntry[] }>('/api/coupons');
            coupons.value = response.data;
        } catch (error) {
            errorMessage.value = error instanceof Error ? error.message : 'Coupons load nahi hue.';
        }
    }

    function openCouponForm(entry?: CouponEntry): void {
        couponFormOpen.value = true;
        if (entry) {
            editingCouponId.value = entry.id;
            couponForm.code = entry.code;
            couponForm.title = entry.title ?? '';
            couponForm.discount_type = entry.discount_type;
            couponForm.discount_value = Number(entry.discount_value);
            couponForm.max_discount_amount = entry.max_discount_amount !== null ? Number(entry.max_discount_amount) : null;
            couponForm.min_order_amount = Number(entry.min_order_amount);
            couponForm.usage_limit = entry.usage_limit;
            couponForm.per_user_limit = entry.per_user_limit;
            couponForm.expires_at = entry.expires_at ?? '';
            couponForm.is_active = entry.is_active;
        } else {
            editingCouponId.value = null;
            couponForm.code = '';
            couponForm.title = '';
            couponForm.discount_type = 'percent';
            couponForm.discount_value = 10;
            couponForm.max_discount_amount = 200;
            couponForm.min_order_amount = 0;
            couponForm.usage_limit = null;
            couponForm.per_user_limit = 1;
            couponForm.expires_at = '';
            couponForm.is_active = true;
        }
    }

    async function saveCoupon(): Promise<void> {
        saving.value = true;
        errorMessage.value = '';
        try {
            const body = JSON.stringify({
                code: couponForm.code.trim().toUpperCase(),
                title: couponForm.title.trim() || null,
                discount_type: couponForm.discount_type,
                discount_value: couponForm.discount_value,
                max_discount_amount: couponForm.discount_type === 'percent' ? (couponForm.max_discount_amount || null) : null,
                min_order_amount: couponForm.min_order_amount || 0,
                usage_limit: couponForm.usage_limit || null,
                per_user_limit: couponForm.per_user_limit || null,
                expires_at: couponForm.expires_at || null,
                is_active: couponForm.is_active,
            });
            if (editingCouponId.value !== null) {
                await request(`/api/coupons/${editingCouponId.value}`, { method: 'PATCH', body });
                showSuccess('Coupon update ho gaya.');
            } else {
                await request('/api/coupons', { method: 'POST', body });
                showSuccess('Naya coupon ban gaya!');
            }
            couponFormOpen.value = false;
            await loadCoupons();
        } catch (error) {
            errorMessage.value = error instanceof Error ? error.message : 'Coupon save nahi hua.';
        } finally {
            saving.value = false;
        }
    }

    async function toggleCouponActive(entry: CouponEntry): Promise<void> {
        saving.value = true;
        errorMessage.value = '';
        try {
            await request(`/api/coupons/${entry.id}`, {
                method: 'PATCH',
                body: JSON.stringify({
                    code: entry.code,
                    title: entry.title,
                    discount_type: entry.discount_type,
                    discount_value: Number(entry.discount_value),
                    max_discount_amount: entry.max_discount_amount !== null ? Number(entry.max_discount_amount) : null,
                    min_order_amount: Number(entry.min_order_amount),
                    usage_limit: entry.usage_limit,
                    per_user_limit: entry.per_user_limit,
                    expires_at: entry.expires_at,
                    is_active: !entry.is_active,
                }),
            });
            await loadCoupons();
        } catch (error) {
            errorMessage.value = error instanceof Error ? error.message : 'Coupon status update nahi hua.';
        } finally {
            saving.value = false;
        }
    }

    async function deleteCoupon(entry: CouponEntry): Promise<void> {
        if (!window.confirm(`Coupon "${entry.code}" delete karein?`)) return;
        saving.value = true;
        errorMessage.value = '';
        try {
            await request(`/api/coupons/${entry.id}`, { method: 'DELETE' });
            showSuccess('Coupon delete ho gaya.');
            await loadCoupons();
        } catch (error) {
            errorMessage.value = error instanceof Error ? error.message : 'Coupon delete nahi hua.';
        } finally {
            saving.value = false;
        }
    }

    async function loadReturns(): Promise<void> {
        loading.value = true;
        errorMessage.value = '';
        try {
            const query = returnsStatusFilter.value !== 'all' ? `?status=${encodeURIComponent(returnsStatusFilter.value)}` : '';
            const response = await request<Page<ReturnRequestEntry>>(`/api/returns${query}`);
            returnRequests.value = response.data;
        } catch (error) {
            errorMessage.value = error instanceof Error ? error.message : 'Return requests load nahi hui.';
        } finally {
            loading.value = false;
        }
    }

    async function reviewReturn(entry: ReturnRequestEntry, action: 'approve' | 'reject'): Promise<void> {
        const prompt = action === 'approve' ? `Return ${entry.return_number} approve karein?` : `Return ${entry.return_number} reject karein?`;
        if (!window.confirm(prompt)) return;
        saving.value = true;
        errorMessage.value = '';
        try {
            await request(`/api/returns/${entry.id}/review`, { method: 'PATCH', body: JSON.stringify({ action }) });
            showSuccess(`Return ${entry.return_number} ${action === 'approve' ? 'approve' : 'reject'} ho gayi.`);
            await loadReturns();
        } catch (error) {
            errorMessage.value = error instanceof Error ? error.message : 'Action fail ho gayi.';
        } finally {
            saving.value = false;
        }
    }

    function openReceiveReturn(entry: ReturnRequestEntry): void {
        receivingReturnId.value = entry.id;
        refundingReturnId.value = null;
        receiveForm.manager_notes = entry.manager_notes ?? '';
        const map: Record<number, { restocked_qty: number; damaged_qty: number }> = {};
        for (const item of entry.items) {
            map[item.id] = { restocked_qty: item.quantity, damaged_qty: 0 };
        }
        receiveForm.items = map;
    }

    async function submitReceiveReturn(entry: ReturnRequestEntry): Promise<void> {
        saving.value = true;
        errorMessage.value = '';
        try {
            await request(`/api/returns/${entry.id}/receive`, {
                method: 'POST',
                body: JSON.stringify({
                    manager_notes: receiveForm.manager_notes || null,
                    items: entry.items.map((item) => ({
                        return_request_item_id: item.id,
                        restocked_qty: Number(receiveForm.items[item.id]?.restocked_qty ?? 0),
                        damaged_qty: Number(receiveForm.items[item.id]?.damaged_qty ?? 0),
                    })),
                }),
            });
            receivingReturnId.value = null;
            showSuccess('Maal receive ho gaya; healthy stock wapas add ho gaya.');
            await loadReturns();
        } catch (error) {
            errorMessage.value = error instanceof Error ? error.message : 'Receive update nahi hua.';
        } finally {
            saving.value = false;
        }
    }

    function openReturnRefund(entry: ReturnRequestEntry): void {
        refundingReturnId.value = entry.id;
        receivingReturnId.value = null;
        const paidBalance = Math.max(0, Number(entry.booking?.paid ?? 0) - Number(entry.booking?.refunded ?? 0));
        refundReturnForm.amount = Math.min(Number(entry.requested_refund_amount), paidBalance || Number(entry.requested_refund_amount));
        refundReturnForm.method = entry.booking?.payment_method === 'razorpay' ? 'razorpay' : 'cash';
        refundReturnForm.reference = '';
        refundReturnForm.notes = `Refund for ${entry.return_number}`;
    }

    async function submitReturnRefund(entry: ReturnRequestEntry): Promise<void> {
        saving.value = true;
        errorMessage.value = '';
        try {
            await request(`/api/returns/${entry.id}/refund`, {
                method: 'POST',
                body: JSON.stringify(refundReturnForm),
            });
            refundingReturnId.value = null;
            showSuccess('Refund issue ho gaya!');
            await loadReturns();
        } catch (error) {
            errorMessage.value = error instanceof Error ? error.message : 'Refund fail ho gaya.';
        } finally {
            saving.value = false;
        }
    }

    function openBookingRefund(booking: Booking): void {
        refundBookingId.value = booking.id;
        paymentBookingId.value = null;
        const remainingPaid = Math.max(0, Number(booking.paid) - Number(booking.refunded ?? 0));
        refundBookingForm.amount = remainingPaid;
        refundBookingForm.method = booking.payment_method === 'razorpay' ? 'razorpay' : 'cash';
        refundBookingForm.reference = '';
        refundBookingForm.notes = `Cancelled order ${booking.order_number ?? `#${booking.id}`} refund`;
    }

    async function submitBookingRefund(): Promise<void> {
        if (refundBookingId.value === null) return;
        saving.value = true;
        errorMessage.value = '';
        try {
            await request(`/api/bookings/${refundBookingId.value}/refund`, {
                method: 'POST',
                body: JSON.stringify(refundBookingForm),
            });
            refundBookingId.value = null;
            showSuccess('Refund save / process ho gaya.');
            await loadBookings();
        } catch (error) {
            errorMessage.value = error instanceof Error ? error.message : 'Refund process nahi hua.';
        } finally {
            saving.value = false;
        }
    }

    async function loadSectionData(): Promise<void> {
        const requestId = ++sectionLoadId;

        try {
            if (section.value === 'stock') await loadStockPage();
            else if (section.value === 'varieties') await Promise.all([loadVarieties(), loadFruitTypes()]);
            else if (section.value === 'customers') await loadCustomers(1);
            else if (section.value === 'bookings') await Promise.all([loadBookingChoices(), loadBookings(1)]);
            else if (section.value === 'returns') await loadReturns();
            else if (section.value === 'reports') await loadReport(1);
            else if (section.value === 'settings') await Promise.all([loadStoreSettings(), loadCoupons()]);
            else {
                window.history.replaceState({}, '', '/app/manager/stock');
                currentPath.value = '/app/manager/stock';
                await loadStockPage();
            }
        } catch (error) {
            if (requestId === sectionLoadId) errorMessage.value = error instanceof Error ? error.message : 'Page load nahi hui.';
        }
    }

    function navigateTo(path: string): void {
        if (path === currentPath.value) return;

        window.history.pushState({}, '', path);
        currentPath.value = path;
        stockFormOpen.value = false;
        bookingFormOpen.value = false;
        showVarietyForm.value = false;
        customerFormOpen.value = false;
        paymentBookingId.value = null;
        closeCustomerHistory();
        errorMessage.value = '';
        window.scrollTo(0, 0);
        void loadSectionData();
    }

    function navigateFromMenu(event: MouseEvent, path: string): void {
        if (event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;

        event.preventDefault();
        navigateTo(path);
    }

    function handlePopState(): void {
        currentPath.value = window.location.pathname;
        stockFormOpen.value = false;
        bookingFormOpen.value = false;
        showVarietyForm.value = false;
        customerFormOpen.value = false;
        paymentBookingId.value = null;
        closeCustomerHistory();
        errorMessage.value = '';
        void loadSectionData();
    }

    onMounted(() => {
        window.addEventListener('popstate', handlePopState);
        void loadSectionData();
    });

    onBeforeUnmount(() => {
        window.removeEventListener('popstate', handlePopState);
        if (searchTimer) clearTimeout(searchTimer);
    });
</script>

<template>
    <div class="min-h-screen bg-stone-50">
        <header class="flex flex-wrap items-center justify-between gap-3 border-b border-stone-200 bg-white px-4 py-3 sm:px-6 lg:px-8">
            <div class="flex min-w-0 items-center gap-3">
                <span
                    class="grid size-10 shrink-0 place-items-center rounded-2xl bg-emerald-800 text-xl text-white"
                    aria-hidden="true"
                >✿</span>
                <div class="min-w-0">
                    <p class="truncate font-bold text-emerald-950">{{ props.user.nursery?.name ?? 'Nursery Saathi' }}</p>
                    <p class="text-xs text-stone-600">Owner panel</p>
                </div>
            </div>
            <div class="flex items-center gap-2">
                <a
                    v-if="props.user.nursery?.slug"
                    :href="`/n/${props.user.nursery.slug}`"
                    target="_blank"
                    rel="noopener"
                    class="inline-flex min-h-11 items-center rounded-xl border border-stone-300 px-3 text-xs font-bold sm:text-sm"
                >Public page</a>
                <button
                    type="button"
                    class="min-h-11 rounded-xl border border-stone-300 px-3 text-sm font-bold"
                    @click="emit('logout')"
                >Sign out</button>
            </div>
        </header>

        <div class="mx-auto grid w-full max-w-7xl gap-4 px-4 py-4 sm:px-6 lg:grid-cols-[14rem_minmax(0,1fr)] lg:gap-7 lg:px-8 lg:py-7">
            <aside class="h-fit rounded-2xl border border-stone-200 bg-white p-2 lg:sticky lg:top-6 lg:p-3">
                <nav
                    class="grid grid-cols-2 gap-1 sm:grid-cols-3 lg:grid-cols-1"
                    aria-label="Owner menu"
                >
                    <a
                        v-for="item in menuItems"
                        :key="item.key"
                        :href="item.href"
                        @click="navigateFromMenu($event, item.href)"
                        :aria-current="section === item.key ? 'page' : undefined"
                        class="flex min-h-11 items-center gap-2 rounded-xl px-2 text-xs font-bold sm:px-3 sm:text-sm"
                        :class="section === item.key ? 'bg-emerald-50 text-emerald-950' : 'text-stone-600 hover:bg-stone-50'"
                    ><span aria-hidden="true">{{ item.icon }}</span><span>{{ item.label }}</span></a>
                </nav>
            </aside>

            <main class="min-w-0">
                <div
                    v-if="successMessage"
                    class="mb-4 flex items-start justify-between gap-3 rounded-2xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-semibold text-emerald-950"
                    role="status"
                ><span>{{ successMessage }}</span><button
                        type="button"
                        aria-label="Dismiss message"
                        @click="successMessage = ''"
                    >×</button></div>
                <p
                    v-if="errorMessage"
                    class="mb-4 rounded-2xl border border-red-200 bg-red-50 px-4 py-3 text-sm leading-6 text-red-900"
                    role="alert"
                >{{ errorMessage }}</p>

                <section
                    v-if="section === 'stock'"
                    class="grid content-start gap-5"
                >
                    <div class="flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
                        <div>
                            <p class="text-sm font-semibold text-emerald-800">Namaste, {{ props.user.name }}</p>
                            <h1 class="mt-1 text-3xl font-bold tracking-tight">Stock & rates</h1>
                            <p class="mt-1 text-sm text-stone-600">Stock sirf aapko dikhta hai. Public page par quantity nahi dikhegi.</p>
                        </div>
                        <button type="button" :aria-expanded="stockFormOpen" class="min-h-12 rounded-xl bg-emerald-800 px-5 font-bold text-white" @click="stockFormOpen = !stockFormOpen">{{ stockFormOpen ? 'Close form' : '+ Add stock item' }}</button>
                    </div>
                    <div class="grid items-start gap-5">
                        <form
                            v-if="stockFormOpen"
                            class="grid gap-3 rounded-3xl border border-emerald-900/10 bg-emerald-50/70 p-4 sm:p-5"
                            @submit.prevent="saveItem"
                        >
                            <div>
                                <h2 class="text-lg font-bold">Add stock item</h2>
                                <p class="text-sm text-stone-600">Har age ya budwood ko alag item rakhein.</p>
                            </div>
                            <label class="grid gap-1.5 text-sm font-bold">Variety
                                <select
                                    v-model.number="itemForm.variety_id"
                                    required
                                    class="min-h-12 rounded-xl border border-stone-300 bg-white px-3 text-base font-normal"
                                >
                                    <option
                                        :value="0"
                                        disabled
                                    >Select variety</option>
                                    <option
                                        v-for="variety in varieties"
                                        :key="variety.id"
                                        :value="variety.id"
                                    >{{ variety.fruit_type }} · {{ variety.name }}</option>
                                </select>
                            </label>
                            <a
                                href="/app/manager/varieties"
                                class="text-sm font-bold text-emerald-900 underline underline-offset-2"
                            >Variety nahi mili? Add variety</a>
                            <div class="grid grid-cols-2 gap-2 rounded-xl bg-white p-1"><button
                                    type="button"
                                    class="min-h-10 rounded-lg text-sm font-bold"
                                    :class="itemForm.type === 'plant' ? 'bg-emerald-800 text-white' : 'text-stone-700'"
                                    @click="itemForm.type = 'plant'"
                                >Plant</button><button
                                    type="button"
                                    class="min-h-10 rounded-lg text-sm font-bold"
                                    :class="itemForm.type === 'budwood' ? 'bg-emerald-800 text-white' : 'text-stone-700'"
                                    @click="itemForm.type = 'budwood'"
                                >Budwood stick</button></div>
                            <div
                                v-if="itemForm.type === 'plant'"
                                class="grid grid-cols-2 gap-2"
                            ><label class="grid gap-1 text-xs font-bold">From age<input
                                        v-model.number="itemForm.age_from"
                                        type="number"
                                        min="1"
                                        required
                                        class="min-h-11 w-full rounded-lg border border-stone-300 bg-white px-2 text-base font-normal"
                                    ></label><label class="grid gap-1 text-xs font-bold">To age<input
                                        v-model.number="itemForm.age_to"
                                        type="number"
                                        min="1"
                                        placeholder="Same age"
                                        class="min-h-11 w-full rounded-lg border border-stone-300 bg-white px-2 text-base font-normal"
                                    ></label></div>
                            <template v-else><label class="grid gap-1.5 text-sm font-bold">Sticks per bundle (optional)<input
                                        v-model.number="itemForm.pieces_per_bundle"
                                        type="number"
                                        min="1"
                                        class="min-h-11 rounded-lg border border-stone-300 bg-white px-3 text-base font-normal"
                                    ></label>
                                <fieldset class="grid gap-2">
                                    <legend class="text-sm font-bold">Available months (optional)</legend>
                                    <div class="grid grid-cols-4 gap-1"><label
                                            v-for="month in monthOptions"
                                            :key="month.value"
                                            class="flex min-h-9 items-center justify-center gap-1 rounded-lg bg-white text-xs font-semibold"
                                        ><input
                                                v-model="itemForm.available_months"
                                                type="checkbox"
                                                :value="month.value"
                                            >{{ month.label }}</label></div>
                                </fieldset>
                            </template>
                            <div class="grid gap-2"><label class="grid gap-1 text-xs font-bold">Price per {{ itemForm.type === 'plant' ? 'plant' : 'stick' }} (₹)<input
                                        v-model.number="itemForm.price"
                                        type="number"
                                        min="0.01"
                                        step="0.01"
                                        required
                                        class="min-h-11 w-full rounded-lg border border-stone-300 bg-white px-2 text-base font-normal"
                                    ></label><label class="grid gap-1 text-xs font-bold">Stock<input
                                        v-model.number="itemForm.stock"
                                        type="number"
                                        min="0"
                                        required
                                        class="min-h-11 w-full rounded-lg border border-stone-300 bg-white px-2 text-base font-normal"
                                    ></label></div>
                            <div class="grid gap-2 rounded-xl border border-stone-200 bg-white p-3">
                                <label class="grid gap-1 text-xs font-bold">Photo for public page (optional)
                                    <input ref="itemImageInput" type="file" accept="image/jpeg,image/png,image/webp" class="min-h-11 rounded-lg border border-stone-300 p-2 text-sm font-normal" @change="setItemImage($event)">
                                </label>
                                <p class="text-xs text-stone-500">JPG, PNG, ya WebP · maximum 2 MB</p>
                                <img v-if="itemImagePreview" :src="itemImagePreview" alt="Selected item photo preview" class="aspect-[4/3] w-full rounded-xl object-cover sm:max-w-xs">
                            </div>
                            <button
                                type="submit"
                                :disabled="saving || varieties.length === 0"
                                class="min-h-12 rounded-xl bg-emerald-800 px-4 font-bold text-white disabled:opacity-50"
                            >{{ saving ? 'Saving…' : 'Add stock item' }}</button>
                        </form>
                    </div>
                     <section class="grid gap-4 rounded-3xl border border-stone-200 bg-white p-4 shadow-sm sm:p-5">
                            <div class="flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
                                <div>
                                    <h2 class="text-xl font-bold">Your stock items</h2>
                                    <p class="mt-1 text-sm text-stone-600">{{ itemTotal }} items</p>
                                </div><input
                                    v-model="itemSearch"
                                    type="search"
                                    placeholder="Search variety"
                                    class="min-h-11 rounded-xl border border-stone-300 px-3 text-sm sm:w-56"
                                    @input="searchItems"
                                >
                            </div>
                            <div class="grid grid-cols-3 gap-1 rounded-xl bg-stone-100 p-1"><button
                                    v-for="filter in ['all', 'plant', 'budwood']"
                                    :key="filter"
                                    type="button"
                                    class="min-h-10 rounded-lg text-xs font-bold capitalize"
                                    :class="itemTypeFilter === filter ? 'bg-white text-emerald-900 shadow-sm' : 'text-stone-600'"
                                    @click="setItemTypeFilter(filter as 'all' | 'plant' | 'budwood')"
                                >{{ filter === 'all' ? 'All' : filter === 'plant' ? 'Plants' : 'Budwood' }}</button></div>
                            <div
                                v-if="loading"
                                class="py-8 text-center text-stone-600"
                                role="status"
                            >Stock load ho raha hai…</div>
                            <p
                                v-else-if="items.length === 0"
                                class="rounded-2xl bg-stone-50 px-4 py-8 text-center text-sm text-stone-600"
                            >Koi stock item nahi mila.</p>
                            <div
                                v-else
                                class="grid gap-4"
                            >
                                <ul
                                    v-if="items.length > 0"
                                    class="grid gap-3 sm:hidden"
                                >
                                    <li
                                        v-for="item in items"
                                        :key="item.id"
                                        class="grid gap-3 rounded-2xl border border-stone-200 p-4"
                                    >
                                        <div class="flex justify-between gap-3">
                                            <div class="flex min-w-0 items-center gap-3">
                                                <img v-if="hasWorkingImage(item)" :src="item.image_url || ''" :alt="`${item.variety.name} photo`" class="size-12 shrink-0 rounded-lg object-cover" @error="markImageBroken(item.id)"><span v-else-if="item.image_url" class="grid size-12 shrink-0 place-items-center rounded-lg bg-emerald-50 text-xl" role="img" :aria-label="`${item.variety.name} photo load nahi hui`">{{ item.type === 'plant' ? '🌱' : '🪴' }}</span>
                                                <div><p class="font-bold">{{ item.variety.name }}</p><p class="text-xs capitalize text-stone-600">{{ item.variety.fruit_type }} · {{ item.type === 'plant' ? `${item.age_label} plant` : 'Budwood stick' }}</p></div>
                                            </div><span
                                                class="h-fit rounded-full px-2 py-1 text-xs font-bold"
                                                :class="item.is_active ? 'bg-emerald-100 text-emerald-900' : 'bg-stone-200 text-stone-700'"
                                            >{{ item.is_active ? 'Active' : 'Hidden' }}</span>
                                        </div>
                                        <div class="grid grid-cols-3 gap-2 text-xs">
                                            <div class="rounded-lg bg-stone-50 p-2">
                                                <p>Price</p><b>₹{{ formatInr(item.price) }}</b>
                                            </div>
                                            <div class="rounded-lg bg-stone-50 p-2">
                                                <p>In stock</p><b>{{ item.stock }}</b>
                                            </div>
                                            <div class="rounded-lg bg-amber-50 p-2">
                                                <p>Available</p><b>{{ item.available_stock }}</b>
                                            </div>
                                        </div>
                                        <div class="grid grid-cols-3 gap-1"><button
                                                type="button"
                                                class="min-h-10 rounded-lg border text-xs font-bold"
                                                @click="editItem(item)"
                                            >Edit</button><button
                                                type="button"
                                                class="min-h-10 rounded-lg text-xs font-bold text-emerald-800"
                                                @click="toggleItem(item)"
                                            >{{ item.is_active ? 'Hide' : 'Show' }}</button><button
                                                type="button"
                                                class="min-h-10 rounded-lg text-xs font-bold text-red-800"
                                                @click="deleteItem(item)"
                                            >Delete</button></div>
                                    </li>
                                </ul>
                                <div
                                    v-if="items.length > 0"
                                    class="hidden overflow-x-auto sm:block"
                                >
                                    <table class="w-full min-w-[780px] text-left text-sm">
                                        <thead>
                                            <tr class="border-b text-xs uppercase text-stone-500">
                                                <th class="px-3 py-3">Variety / item</th>
                                                <th class="px-3 py-3">Rate</th>
                                                <th class="px-3 py-3">Stock</th>
                                                <th class="px-3 py-3">Reserved</th>
                                                <th class="px-3 py-3">Available</th>
                                                <th class="px-3 py-3">Status</th>
                                                <th class="px-3 py-3 text-right">Action</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <tr
                                                v-for="item in items"
                                                :key="item.id"
                                                class="border-b last:border-0"
                                            >
                                                <td class="px-3 py-4"><div class="flex items-center gap-3"><img v-if="hasWorkingImage(item)" :src="item.image_url || ''" :alt="`${item.variety.name} photo`" class="size-10 shrink-0 rounded-lg object-cover" @error="markImageBroken(item.id)"><span v-else-if="item.image_url" class="grid size-10 shrink-0 place-items-center rounded-lg bg-emerald-50" role="img" :aria-label="`${item.variety.name} photo load nahi hui`">{{ item.type === 'plant' ? '🌱' : '🪴' }}</span><div><b>{{ item.variety.name }}</b>
                                                    <p class="text-xs capitalize text-stone-500">{{ item.variety.fruit_type }} · {{ item.type === 'plant' ? `${item.age_label} plant` : 'Budwood stick' }}</p></div></div>
                                                </td>
                                                <td class="px-3 py-4">₹{{ formatInr(item.price) }} / {{ item.unit }}</td>
                                                <td class="px-3 py-4">{{ item.stock }}</td>
                                                <td class="px-3 py-4">{{ item.reserved_stock }}</td>
                                                <td class="px-3 py-4 font-bold">{{ item.available_stock }}</td>
                                                <td class="px-3 py-4">{{ item.is_active ? 'Active' : 'Hidden' }}</td>
                                                <td class="px-3 py-4 text-right"><button
                                                        type="button"
                                                        class="rounded-lg border px-3 py-2 text-xs font-bold"
                                                        @click="editItem(item)"
                                                    >Edit</button> <button
                                                        type="button"
                                                        class="px-2 py-2 text-xs font-bold text-emerald-800"
                                                        @click="toggleItem(item)"
                                                    >{{ item.is_active ? 'Hide' : 'Show' }}</button> <button
                                                        type="button"
                                                        class="px-2 py-2 text-xs font-bold text-red-800"
                                                        @click="deleteItem(item)"
                                                    >Delete</button></td>
                                            </tr>
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                            <nav
                                v-if="itemLastPage > 1"
                                class="flex items-center justify-between border-t pt-3"
                            ><span class="text-xs text-stone-600">Page {{ itemPage }} of {{ itemLastPage }}</span>
                                <div class="flex gap-2"><button
                                        type="button"
                                        :disabled="itemPage <= 1 || loading"
                                        class="min-h-10 rounded-lg border px-3 text-xs font-bold disabled:opacity-40"
                                        @click="itemPage--; loadItems()"
                                    >Previous</button><button
                                        type="button"
                                        :disabled="itemPage >= itemLastPage || loading"
                                        class="min-h-10 rounded-lg border px-3 text-xs font-bold disabled:opacity-40"
                                        @click="itemPage++; loadItems()"
                                    >Next</button></div>
                            </nav>
                        </section>
                </section>

                <section
                    v-else-if="section === 'varieties'"
                    class="grid content-start gap-5"
                >
                    <div class="flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
                        <div>
                            <p class="text-sm font-semibold text-emerald-800">Owner managed</p>
                            <h1 class="mt-1 text-3xl font-bold">Varieties</h1>
                            <p class="mt-1 text-sm text-stone-600">Jo variety aapke paas nahi hai use disable karein. Disabled variety aur uska stock public page par nahi dikhega.</p>
                        </div><button
                            type="button"
                            class="min-h-12 rounded-xl bg-emerald-800 px-5 font-bold text-white"
                            @click="showVarietyForm = !showVarietyForm"
                        >+ Add variety</button>
                    </div>
                    <form
                        v-if="showVarietyForm"
                        class="grid gap-3 rounded-2xl border border-emerald-900/10 bg-emerald-50 p-4 sm:grid-cols-[1fr_1fr_auto] sm:items-end"
                        @submit.prevent="saveVariety"
                    ><label class="grid gap-1 text-xs font-bold">Fruit type<select
                                v-model="varietyForm.fruit_type"
                                required
                                class="min-h-11 rounded-xl border border-stone-300 bg-white px-3 text-base font-normal"
                            ><option v-for="fruitType in fruitTypes" :key="fruitType" :value="fruitType" class="capitalize">{{ fruitType }}</option><option value="__new__">+ Add new fruit type</option></select></label><label v-if="varietyForm.fruit_type === '__new__'" class="grid gap-1 text-xs font-bold">New fruit type<input
                                v-model="newFruitType"
                                required
                                maxlength="80"
                                pattern="[A-Za-z0-9_-]+"
                                placeholder="e.g. kiwi"
                                class="min-h-11 rounded-xl border border-stone-300 bg-white px-3 text-base font-normal"
                            ><span class="text-[11px] font-normal text-stone-500">Letters, numbers, hyphen ya underscore use karein.</span></label><label class="grid gap-1 text-xs font-bold">Variety name<input
                                v-model="varietyForm.name"
                                required
                                maxlength="150"
                                placeholder="Super Chief"
                                class="min-h-11 rounded-xl border border-stone-300 bg-white px-3 text-base font-normal"
                            ></label><button
                            type="submit"
                            :disabled="saving"
                            class="min-h-11 rounded-xl bg-emerald-800 px-4 font-bold text-white"
                        >{{ saving ? 'Saving…' : 'Save variety' }}</button></form>
                    <section class="grid gap-4 rounded-3xl border border-stone-200 bg-white p-4 shadow-sm sm:p-5">
                        <div class="grid gap-3">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <p class="text-sm font-semibold text-stone-600">{{ varietyTotal }} matching varieties</p>
                                <button
                                    v-if="hasActiveVarietyFilters"
                                    type="button"
                                    class="min-h-10 rounded-lg px-3 text-sm font-bold text-emerald-900 underline underline-offset-2"
                                    @click="clearVarietyFilters"
                                >Clear filters</button>
                            </div>
                            <label class="grid gap-1.5 text-xs font-bold">Search variety or fruit
                                <input
                                    v-model="varietySearch"
                                    type="search"
                                    placeholder="e.g. Fuji, Fuyu, apple"
                                    class="min-h-12 rounded-xl border border-stone-300 px-3 text-base font-normal"
                                    @input="searchVarietyList"
                                >
                            </label>
                            <div class="grid gap-3 sm:grid-cols-2">
                                <label class="grid gap-1.5 text-xs font-bold">Fruit type
                                    <select
                                        v-model="varietyFruitFilter"
                                        class="min-h-12 rounded-xl border border-stone-300 bg-white px-3 text-base font-normal"
                                        @change="filterVarietiesByFruit"
                                    >
                                        <option value="all">All fruit types</option>
                                        <option v-for="fruitType in fruitTypes" :key="fruitType" :value="fruitType" class="capitalize">{{ fruitType }}</option>
                                    </select>
                                </label>
                                <fieldset class="grid gap-1.5">
                                    <legend class="text-xs font-bold">Availability in your nursery</legend>
                                    <div class="grid grid-cols-3 gap-1 rounded-xl bg-stone-100 p-1">
                                        <button
                                            v-for="filter in varietyStatusOptions"
                                            :key="filter.value"
                                            type="button"
                                            :aria-pressed="varietyStatusFilter === filter.value"
                                            class="min-h-10 rounded-lg px-2 text-xs font-bold transition"
                                            :class="varietyStatusFilter === filter.value ? 'bg-white text-emerald-950 shadow-sm' : 'text-stone-600 hover:bg-white/70'"
                                            @click="filterVarietiesByStatus(filter.value)"
                                        >{{ filter.label }}</button>
                                    </div>
                                </fieldset>
                            </div>
                        </div>
                        <div v-if="varietyListLoading" class="py-8 text-center text-stone-600" role="status">
                            Varieties load ho rahi hain…
                        </div>
                        <div v-else-if="varieties.length === 0" class="grid justify-items-center gap-3 rounded-2xl bg-stone-50 px-4 py-8 text-center">
                            <p class="text-sm text-stone-600">Is search ya filter mein koi variety nahi mili.</p>
                            <button
                                v-if="hasActiveVarietyFilters"
                                type="button"
                                class="min-h-10 rounded-lg border border-stone-300 px-4 text-sm font-bold"
                                @click="clearVarietyFilters"
                            >Clear filters</button>
                        </div>
                        <ul v-else class="grid gap-2 sm:hidden">
                            <li
                                v-for="variety in varieties"
                                :key="variety.id"
                                class="flex items-center justify-between gap-3 rounded-xl border border-stone-100 p-3"
                            ><div class="grid gap-2"><span><b>{{ variety.name }}</b><span class="ml-1 text-xs capitalize text-stone-600">· {{ variety.fruit_type }}</span></span><span class="w-fit rounded-full px-2.5 py-1 text-xs font-bold" :class="variety.nursery_is_active === false ? 'bg-stone-100 text-stone-700' : 'bg-emerald-100 text-emerald-900'">{{ variety.nursery_is_active === false ? 'Disabled in your nursery' : 'Enabled in your nursery' }}</span><button type="button" :disabled="saving" class="min-h-10 rounded-lg border px-3 text-xs font-bold disabled:opacity-50" :class="variety.nursery_is_active === false ? 'border-emerald-300 text-emerald-800' : 'border-amber-300 text-amber-900'" @click="setVarietyActive(variety)">{{ variety.nursery_is_active === false ? 'Enable variety' : 'Disable variety' }}</button></div></li>
                        </ul>
                        <div v-if="!varietyListLoading && varieties.length > 0" class="hidden overflow-x-auto sm:block">
                            <table class="w-full min-w-[600px] text-left text-sm">
                                <thead>
                                    <tr class="border-b text-xs uppercase text-stone-500">
                                        <th class="px-3 py-3">Fruit type</th>
                                        <th class="px-3 py-3">Variety name</th>
                                        <th class="px-3 py-3">Your nursery</th>
                                        <th class="px-3 py-3 text-right">Action</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr
                                        v-for="variety in varieties"
                                        :key="variety.id"
                                        class="border-b last:border-0"
                                    >
                                        <td class="px-3 py-4 capitalize">{{ variety.fruit_type }}</td>
                                        <td class="px-3 py-4 font-bold">{{ variety.name }}</td>
                                        <td class="px-3 py-4"><span class="rounded-full px-2.5 py-1 text-xs font-bold" :class="variety.nursery_is_active === false ? 'bg-stone-100 text-stone-700' : 'bg-emerald-100 text-emerald-900'">{{ variety.nursery_is_active === false ? 'Disabled' : 'Enabled' }}</span></td>
                                        <td class="px-3 py-4 text-right"><button type="button" :disabled="saving" class="min-h-10 rounded-lg border px-3 text-xs font-bold disabled:opacity-50" :class="variety.nursery_is_active === false ? 'border-emerald-300 text-emerald-800' : 'border-amber-300 text-amber-900'" @click="setVarietyActive(variety)">{{ variety.nursery_is_active === false ? 'Enable' : 'Disable' }}</button></td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                        <nav
                            v-if="!varietyListLoading && varietyLastPage > 1"
                            class="flex justify-between border-t pt-3"
                        ><span class="text-xs text-stone-600">Page {{ varietyPage }} of {{ varietyLastPage }}</span>
                            <div class="flex gap-2"><button
                                    type="button"
                                    :disabled="varietyPage <= 1"
                                    class="min-h-10 rounded-lg border px-3 text-xs font-bold"
                                    @click="loadVarieties(varietyPage - 1)"
                                >Previous</button><button
                                    type="button"
                                    :disabled="varietyPage >= varietyLastPage"
                                    class="min-h-10 rounded-lg border px-3 text-xs font-bold"
                                    @click="loadVarieties(varietyPage + 1)"
                                >Next</button></div>
                        </nav>
                    </section>
                </section>

                <section
                    v-else-if="section === 'customers'"
                    class="grid content-start gap-5"
                >
                    <div class="flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
                        <div>
                            <h1 class="text-3xl font-bold">Customers</h1>
                            <p class="mt-1 text-sm text-stone-600">{{ customerTotal }} customers · Phone se jaldi search karein.</p>
                        </div><button
                            type="button"
                            class="min-h-12 rounded-xl bg-emerald-800 px-5 font-bold text-white"
                            @click="customerFormOpen = !customerFormOpen"
                        >+ Add customer</button>
                    </div>
                    <form
                        v-if="customerFormOpen"
                        class="grid gap-3 rounded-2xl border border-stone-200 bg-white p-4 sm:grid-cols-2"
                        @submit.prevent="createCustomer(customerForm)"
                    ><label class="grid gap-1 text-xs font-bold">Name<input
                                v-model="customerForm.name"
                                required
                                class="min-h-11 rounded-xl border px-3 text-base font-normal"
                            ></label><label class="grid gap-1 text-xs font-bold">Phone (required)<input
                                v-model="customerForm.phone"
                                type="tel"
                                required
                                class="min-h-11 rounded-xl border px-3 text-base font-normal"
                            ></label><label class="grid gap-1 text-xs font-bold">Village / city<input
                                v-model="customerForm.village_city"
                                class="min-h-11 rounded-xl border px-3 text-base font-normal"
                            ></label><label class="grid gap-1 text-xs font-bold">Aadhaar (optional)<input
                                v-model="customerForm.aadhaar"
                                inputmode="numeric"
                                maxlength="12"
                                placeholder="12 digits"
                                class="min-h-11 rounded-xl border px-3 text-base font-normal"
                            ></label><label class="grid gap-1 text-xs font-bold sm:col-span-2">Address<textarea
                                v-model="customerForm.address"
                                rows="2"
                                class="rounded-xl border px-3 py-2 text-base font-normal"
                            ></textarea></label><label class="grid gap-1 text-xs font-bold sm:col-span-2">Notes<textarea
                                v-model="customerForm.notes"
                                rows="2"
                                class="rounded-xl border px-3 py-2 text-base font-normal"
                            ></textarea></label><button
                            type="submit"
                            :disabled="saving"
                            class="min-h-12 rounded-xl bg-emerald-800 font-bold text-white"
                        >{{ saving ? 'Saving…' : 'Save customer' }}</button></form>
                    <section class="grid gap-3 rounded-3xl border border-stone-200 bg-white p-4 shadow-sm"><input
                            v-model="customerSearch"
                            type="search"
                            placeholder="Search name (any case) or phone"
                            class="min-h-12 rounded-xl border px-4"
                            @input="searchCustomers"
                        >
                        <div
                            v-if="loading"
                            class="py-7 text-center text-stone-600"
                        >Customers load ho rahe hain…</div>
                        <p
                            v-else-if="customers.length === 0"
                            class="py-7 text-center text-sm text-stone-600"
                        >Customer nahi mile.</p>
                        <ul
                            v-else-if="!loading"
                            class="grid gap-2 sm:hidden"
                        >
                            <li
                                v-for="customer in customers"
                                :key="customer.id"
                                class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-stone-100 p-3"
                            >
                                <div><b>{{ customer.name }}</b>
                                    <p class="text-sm text-stone-600">{{ customer.phone }} · {{ customer.village_city || 'City not added' }} · {{ customer.bookings_count }} booking(s)</p>
                                    <p
                                        v-if="customer.aadhaar_masked"
                                        class="text-xs text-stone-500"
                                    >Aadhaar: {{ customer.aadhaar_masked }}</p>
                                </div><button
                                    type="button"
                                    class="min-h-10 rounded-lg border px-3 text-xs font-bold"
                                    @click="showCustomer(customer)"
                                >Booking history</button>
                            </li>
                        </ul>
                        <div v-if="!loading && customers.length > 0" class="hidden overflow-x-auto sm:block">
                            <table class="w-full min-w-[760px] text-left text-sm">
                                <thead>
                                    <tr class="border-b border-stone-200 text-xs uppercase tracking-wide text-stone-500">
                                        <th class="px-3 py-3">Customer</th>
                                        <th class="px-3 py-3">Phone</th>
                                        <th class="px-3 py-3">Village / city</th>
                                        <th class="px-3 py-3">Bookings</th>
                                        <th class="px-3 py-3">Aadhaar</th>
                                        <th class="px-3 py-3 text-right">Action</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr v-for="customer in customers" :key="customer.id" class="border-b border-stone-100 last:border-0">
                                        <td class="px-3 py-4 font-bold">{{ customer.name }}</td>
                                        <td class="px-3 py-4">{{ customer.phone }}</td>
                                        <td class="px-3 py-4">{{ customer.village_city || '—' }}</td>
                                        <td class="px-3 py-4">{{ customer.bookings_count }}</td>
                                        <td class="px-3 py-4 font-mono text-xs">{{ customer.aadhaar_masked || '—' }}</td>
                                        <td class="px-3 py-3 text-right"><button type="button" class="min-h-10 rounded-lg border border-stone-300 px-3 text-xs font-bold" @click="showCustomer(customer)">Booking history</button></td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                        <nav
                            v-if="customerLastPage > 1"
                            class="flex justify-between border-t pt-3"
                        ><span class="text-xs text-stone-600">Page {{ customerPage }} of {{ customerLastPage }}</span>
                            <div class="flex gap-2"><button
                                    type="button"
                                    :disabled="customerPage <= 1"
                                    class="min-h-10 rounded-lg border px-3 text-xs font-bold"
                                    @click="loadCustomers(customerPage - 1)"
                                >Previous</button><button
                                    type="button"
                                    :disabled="customerPage >= customerLastPage"
                                    class="min-h-10 rounded-lg border px-3 text-xs font-bold"
                                    @click="loadCustomers(customerPage + 1)"
                                >Next</button></div>
                        </nav>
                    </section>
                </section>

                <section
                    v-else-if="section === 'bookings'"
                    class="grid content-start gap-5"
                >
                    <div class="flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
                        <div>
                            <h1 class="text-3xl font-bold">Bookings</h1>
                            <p class="mt-1 text-sm text-stone-600">Phone par aaye order yahan record karein. Confirm karne par stock reserve hota hai.</p>
                        </div>
                        <button type="button" :aria-expanded="bookingFormOpen" class="min-h-12 rounded-xl bg-emerald-800 px-5 font-bold text-white" @click="bookingFormOpen = !bookingFormOpen">{{ bookingFormOpen ? 'Close form' : '+ New booking' }}</button>
                    </div>
                    <form
                        v-if="bookingFormOpen"
                        class="grid gap-3 rounded-3xl border border-emerald-900/10 bg-emerald-50/70 p-4 sm:p-5"
                        @submit.prevent="saveBooking"
                    >
                        <h2 class="text-lg font-bold">New booking</h2>
                        <label class="grid gap-1 text-xs font-bold">Find customer by phone or name<input
                                v-model="bookingCustomerSearch"
                                type="search"
                                placeholder="Name ke 2+ letters ya phone digits"
                                class="min-h-12 rounded-xl border bg-white px-4 text-base font-normal"
                                @input="searchBookingCustomers"
                            ></label>
                        <ul
                            v-if="customerMatches.length"
                            class="grid gap-1 rounded-xl bg-white p-2"
                        >
                            <li
                                v-for="customer in customerMatches"
                                :key="customer.id"
                            ><button
                                    type="button"
                                    class="min-h-11 w-full rounded-lg px-3 text-left text-sm hover:bg-stone-50"
                                    @click="selectCustomer(customer)"
                                ><b>{{ customer.name }}</b> · {{ customer.phone }}</button></li>
                        </ul>
                        <div
                            v-if="selectedCustomer"
                            class="flex items-center justify-between rounded-xl bg-white px-3 py-2 text-sm"
                        ><span><b>{{ selectedCustomer.name }}</b> · {{ selectedCustomer.phone }}</span><button
                                type="button"
                                class="font-bold text-red-800"
                                @click="selectedCustomer = null; bookingCustomerSearch = ''"
                            >Change</button></div>
                        <button
                            v-else
                            type="button"
                            class="min-h-10 justify-self-start text-sm font-bold text-emerald-900 underline"
                            @click="newBookingCustomer = !newBookingCustomer"
                        >{{ newBookingCustomer ? 'Close new customer form' : '+ New customer' }}</button>
                        <div
                            v-if="newBookingCustomer && !selectedCustomer"
                            class="grid gap-2 rounded-xl bg-white p-3 sm:grid-cols-2"
                        ><label class="grid gap-1 text-xs font-bold">Name<input
                                    v-model="bookingCustomerForm.name"
                                    required
                                    class="min-h-10 rounded-lg border px-3 text-base font-normal"
                                ></label><label class="grid gap-1 text-xs font-bold">Phone<input
                                    v-model="bookingCustomerForm.phone"
                                    required
                                    type="tel"
                                    class="min-h-10 rounded-lg border px-3 text-base font-normal"
                                ></label><label class="grid gap-1 text-xs font-bold">Village / city<input
                                    v-model="bookingCustomerForm.village_city"
                                    class="min-h-10 rounded-lg border px-3 text-base font-normal"
                                ></label><label class="grid gap-1 text-xs font-bold">Aadhaar optional<input
                                    v-model="bookingCustomerForm.aadhaar"
                                    inputmode="numeric"
                                    maxlength="12"
                                    class="min-h-10 rounded-lg border px-3 text-base font-normal"
                                ></label><button
                                type="button"
                                :disabled="saving"
                                class="min-h-10 rounded-lg bg-emerald-800 px-3 text-sm font-bold text-white sm:col-span-2"
                                @click="saveNewBookingCustomer"
                            >{{ saving ? 'Saving…' : 'Save and select customer' }}</button></div>
                        <div class="grid gap-2 sm:grid-cols-2"><label class="grid gap-1 text-xs font-bold">Booking date<input
                                    v-model="bookingForm.booking_date"
                                    type="date"
                                    required
                                    class="min-h-11 rounded-xl border bg-white px-3 text-base font-normal"
                                ></label><label class="grid gap-1 text-xs font-bold">Expected delivery (optional)<input
                                    v-model="bookingForm.expected_delivery_date"
                                    type="date"
                                    class="min-h-11 rounded-xl border bg-white px-3 text-base font-normal"
                                ></label></div>
                        <div class="grid gap-2">
                            <div
                                v-for="(line, index) in bookingLines"
                                :key="index"
                                class="grid grid-cols-[minmax(0,1fr)_5rem_2.5rem] gap-2"
                            ><select
                                    v-model.number="line.nursery_item_id"
                                    required
                                    class="min-h-11 min-w-0 rounded-lg border bg-white px-2 text-sm"
                                >
                                    <option
                                        :value="0"
                                        disabled
                                    >Select item</option>
                                    <option
                                        v-for="item in bookingItems"
                                        :key="item.id"
                                        :value="item.id"
                                    >{{ item.variety.name }} · {{ item.type === 'plant' ? item.age_label : 'Budwood' }} · {{ item.available_stock }} available · ₹{{ formatInr(item.price) }}</option>
                                </select><input
                                    v-model.number="line.quantity"
                                    type="number"
                                    min="1"
                                    :max="bookingItemForLine(index)?.available_stock"
                                    required
                                    aria-label="Quantity"
                                    class="min-h-11 w-full rounded-lg border px-2 text-base"
                                ><button
                                    type="button"
                                    class="rounded-lg text-red-800"
                                    aria-label="Remove item"
                                    @click="removeBookingLine(index)"
                                >×</button><p v-if="bookingLineWarning(index)" class="col-span-3 rounded-lg bg-red-50 px-3 py-2 text-xs font-semibold leading-5 text-red-800" role="alert">{{ bookingLineWarning(index) }}</p></div><button
                                type="button"
                                class="min-h-10 justify-self-start text-sm font-bold text-emerald-900"
                                @click="addBookingLine"
                            >+ Add another item</button>
                        </div>
                        <label class="grid gap-1 text-xs font-bold">Requirement notes<textarea
                                v-model="bookingForm.requirement_notes"
                                rows="2"
                                class="rounded-xl border bg-white px-3 py-2 text-base font-normal"
                            ></textarea></label>
                        <div class="flex flex-wrap items-center justify-between gap-3">
                            <div><p class="font-bold">Estimate: ₹{{ formatInr(bookingEstimate) }}</p><p class="mt-1 text-xs text-stone-600">Save se pehle stock check hoga. Confirm karne par stock reserve hoga.</p></div><button
                                type="submit"
                                :disabled="saving || !bookingFormValid || bookingItems.length === 0"
                                class="min-h-12 rounded-xl bg-emerald-800 px-5 font-bold text-white disabled:opacity-50"
                            >{{ saving ? 'Saving…' : 'Save booking' }}</button>
                        </div>
                    </form>
                    <section class="grid gap-3 rounded-3xl border border-stone-200 bg-white p-4 shadow-sm">
                        <div class="grid gap-3 sm:grid-cols-[minmax(0,1fr)_12rem]"><input
                                v-model="bookingSearch"
                                type="search"
                                placeholder="Search customer / phone"
                                class="min-h-11 rounded-xl border px-3"
                                @input="searchBookingList"
                            ><select
                                v-model="bookingStatusFilter"
                                class="min-h-11 rounded-xl border bg-white px-3"
                                @change="loadBookings(1)"
                            >
                                <option value="all">All bookings</option>
                                <option value="new">New</option>
                                <option value="pending_payment">Pending payment</option>
                                <option value="confirmed">Confirmed</option>
                                <option value="delivered">Delivered</option>
                                <option value="cancelled">Cancelled</option>
                            </select></div>
                        <div
                            v-if="loading"
                            class="py-8 text-center text-stone-600"
                        >Bookings load ho rahi hain…</div>
                        <p
                            v-else-if="bookings.length === 0"
                            class="py-8 text-center text-sm text-stone-600"
                        >Abhi booking nahi hai.</p>
                        <ul
                            v-else
                            class="grid gap-3"
                        >
                            <li
                                v-for="booking in bookings"
                                :key="booking.id"
                                class="grid gap-3 rounded-2xl border border-stone-200 p-4"
                            >
                                <div class="flex flex-wrap items-start justify-between gap-2">
                                    <div>
                                        <p class="font-bold">
                                            {{ booking.order_number ? booking.order_number : `#${booking.id}` }} · {{ booking.customer.name }}
                                        </p>
                                        <p class="text-xs text-stone-600">
                                            {{ booking.customer.phone }} · {{ booking.booking_date }}
                                            <template v-if="booking.fulfillment_type">
                                                · {{ booking.fulfillment_type === 'pickup' ? 'Self-Pickup' : 'Home Delivery' }}
                                            </template>
                                        </p>
                                    </div>
                                    <div class="flex flex-wrap items-center gap-1.5">
                                        <span
                                            v-if="booking.source === 'online'"
                                            class="rounded-full bg-emerald-100 px-2.5 py-1 text-xs font-bold text-emerald-900"
                                        >Online</span>
                                        <span
                                            class="rounded-full px-2.5 py-1 text-xs font-bold capitalize"
                                            :class="booking.payment_status === 'paid' ? 'bg-emerald-100 text-emerald-900' : 'bg-amber-100 text-amber-950'"
                                        >{{ booking.payment_status }}</span>
                                        <span class="rounded-full bg-stone-100 px-2.5 py-1 text-xs font-bold capitalize">{{ booking.status.replace('_', ' ') }}</span>
                                    </div>
                                </div>
                                <p
                                    v-if="booking.shipping_address"
                                    class="rounded-lg bg-stone-50 px-3 py-2 text-xs text-stone-700"
                                ><b>Address:</b> {{ booking.shipping_address }}</p>
                                <ul class="grid gap-1 text-sm text-stone-700">
                                    <li
                                        v-for="line in booking.lines"
                                        :key="line.id"
                                    >{{ line.item_description }} · {{ line.quantity }} × ₹{{ formatInr(line.rate) }}</li>
                                </ul>
                                <div class="grid grid-cols-3 gap-2 text-xs">
                                    <div class="rounded-lg bg-stone-50 p-2">Total<b class="mt-1 block">₹{{ formatInr(booking.total) }}</b><span v-if="Number(booking.discount_amount ?? 0) > 0" class="block text-[11px] font-semibold text-emerald-800">-₹{{ formatInr(booking.discount_amount ?? 0) }} ({{ booking.coupon_code || 'Welcome' }})</span></div>
                                    <div class="rounded-lg bg-emerald-50 p-2">Paid<b class="mt-1 block">₹{{ formatInr(booking.paid) }}</b></div>
                                    <div class="rounded-lg bg-amber-50 p-2">
                                        {{ Number(booking.refunded ?? 0) > 0 ? 'Refunded' : 'Due' }}
                                        <b class="mt-1 block">₹{{ formatInr(Number(booking.refunded ?? 0) > 0 ? (booking.refunded ?? 0) : booking.due) }}</b>
                                    </div>
                                </div>
                                <div
                                    v-if="booking.requirement_notes"
                                    class="text-sm text-stone-600"
                                >Note: {{ booking.requirement_notes }}</div>
                                <div class="flex flex-wrap gap-2"><button
                                        v-if="booking.status === 'new'"
                                        type="button"
                                        :disabled="saving"
                                        class="min-h-10 rounded-lg bg-emerald-800 px-3 text-xs font-bold text-white"
                                        @click="updateBookingStatus(booking, 'confirmed')"
                                    >Confirm & reserve</button><button
                                        v-if="booking.status === 'confirmed'"
                                        type="button"
                                        :disabled="saving"
                                        class="min-h-10 rounded-lg bg-emerald-800 px-3 text-xs font-bold text-white"
                                        @click="updateBookingStatus(booking, 'delivered')"
                                    >Mark delivered</button><button
                                        v-if="booking.status === 'new' || booking.status === 'confirmed' || booking.status === 'pending_payment'"
                                        type="button"
                                        :disabled="saving"
                                        class="min-h-10 rounded-lg border border-red-200 px-3 text-xs font-bold text-red-800"
                                        @click="updateBookingStatus(booking, 'cancelled')"
                                    >Cancel booking</button><button
                                        v-if="booking.status !== 'cancelled' && Number(booking.due) > 0"
                                        type="button"
                                        class="min-h-10 rounded-lg border border-stone-300 px-3 text-xs font-bold"
                                        @click="openPayment(booking)"
                                    >Record payment</button><button
                                        v-if="booking.status === 'cancelled' && Number(booking.paid) - Number(booking.refunded ?? 0) > 0"
                                        type="button"
                                        class="min-h-10 rounded-lg border border-amber-300 bg-amber-50 px-3 text-xs font-bold text-amber-950"
                                        @click="openBookingRefund(booking)"
                                    >Issue refund</button></div>
                                <form
                                    v-if="refundBookingId === booking.id"
                                    class="grid gap-2 rounded-xl bg-amber-50 p-3 sm:grid-cols-2"
                                    @submit.prevent="submitBookingRefund"
                                >
                                    <label class="grid gap-1 text-xs font-bold">Refund Amount (₹)<input v-model.number="refundBookingForm.amount" type="number" min="0.01" step="0.01" required class="min-h-10 rounded-lg border bg-white px-3 text-base font-normal"></label>
                                    <label class="grid gap-1 text-xs font-bold">Method
                                        <select v-model="refundBookingForm.method" class="min-h-10 rounded-lg border bg-white px-3">
                                            <option v-if="booking.payment_method === 'razorpay'" value="razorpay">Razorpay Auto-Refund</option>
                                            <option value="cash">Cash</option>
                                            <option value="upi">UPI</option>
                                            <option value="bank_transfer">Bank transfer</option>
                                            <option value="other">Other</option>
                                        </select>
                                    </label>
                                    <label class="grid gap-1 text-xs font-bold sm:col-span-2">Notes<input v-model="refundBookingForm.notes" class="min-h-10 rounded-lg border bg-white px-3 text-sm font-normal"></label>
                                    <div class="flex gap-2 sm:col-span-2">
                                        <button type="submit" :disabled="saving" class="min-h-10 flex-1 rounded-lg bg-emerald-800 font-bold text-white">{{ saving ? 'Processing…' : 'Confirm refund' }}</button>
                                        <button type="button" class="min-h-10 rounded-lg border bg-white px-3 font-bold" @click="refundBookingId = null">Close</button>
                                    </div>
                                </form>
                                <form
                                    v-if="paymentBookingId === booking.id"
                                    class="grid gap-2 rounded-xl bg-stone-50 p-3 sm:grid-cols-2"
                                    @submit.prevent="savePayment"
                                ><label class="grid gap-1 text-xs font-bold">Amount (₹)<input
                                            v-model.number="paymentForm.amount"
                                            type="number"
                                            min="0.01"
                                            :max="booking.due"
                                            step="0.01"
                                            required
                                            class="min-h-10 rounded-lg border px-3 text-base font-normal"
                                        ></label><label class="grid gap-1 text-xs font-bold">Received date<input
                                            v-model="paymentForm.paid_at"
                                            type="date"
                                            required
                                            class="min-h-10 rounded-lg border px-3 text-base font-normal"
                                        ></label><label class="grid gap-1 text-xs font-bold">Method<select
                                            v-model="paymentForm.method"
                                            class="min-h-10 rounded-lg border bg-white px-3"
                                        >
                                            <option value="cash">Cash</option>
                                            <option value="upi">UPI</option>
                                            <option value="bank_transfer">Bank transfer</option>
                                            <option value="other">Other</option>
                                        </select></label><label class="grid gap-1 text-xs font-bold">Reference (optional)<input
                                            v-model="paymentForm.reference"
                                            class="min-h-10 rounded-lg border px-3 text-base font-normal"
                                        ></label>
                                    <div class="flex gap-2 sm:col-span-2"><button
                                            type="submit"
                                            :disabled="saving"
                                            class="min-h-10 flex-1 rounded-lg bg-emerald-800 font-bold text-white"
                                        >{{ saving ? 'Saving…' : 'Save payment' }}</button><button
                                            type="button"
                                            class="min-h-10 rounded-lg border px-3 font-bold"
                                            @click="paymentBookingId = null"
                                        >Close</button></div>
                                </form>
                            </li>
                        </ul>
                        <nav
                            v-if="bookingLastPage > 1"
                            class="flex justify-between border-t pt-3"
                        ><span class="text-xs text-stone-600">{{ bookingTotal }} bookings · Page {{ bookingPage }} of {{ bookingLastPage }}</span>
                            <div class="flex gap-2"><button
                                    type="button"
                                    :disabled="bookingPage <= 1"
                                    class="min-h-10 rounded-lg border px-3 text-xs font-bold"
                                    @click="loadBookings(bookingPage - 1)"
                                >Previous</button><button
                                    type="button"
                                    :disabled="bookingPage >= bookingLastPage"
                                    class="min-h-10 rounded-lg border px-3 text-xs font-bold"
                                    @click="loadBookings(bookingPage + 1)"
                                >Next</button></div>
                        </nav>
                    </section>
                </section>

                <section
                    v-else-if="section === 'returns'"
                    class="grid content-start gap-5"
                >
                    <div class="flex flex-wrap items-end justify-between gap-3">
                        <div>
                            <h1 class="text-3xl font-bold">Returns & Refunds</h1>
                            <p class="mt-1 text-sm text-stone-600">Customer return requests inspect karein, healthy stock wapas jodein aur Razorpay / manual refund issue karein.</p>
                        </div>
                        <select v-model="returnsStatusFilter" class="min-h-11 rounded-xl border bg-white px-3 text-sm" @change="loadReturns()">
                            <option value="all">All returns</option>
                            <option value="requested">Requested</option>
                            <option value="approved">Approved</option>
                            <option value="received">Received</option>
                            <option value="refunded">Refunded</option>
                            <option value="rejected">Rejected</option>
                        </select>
                    </div>

                    <div v-if="loading" class="py-10 text-center text-stone-600">Returns load ho rahi hain…</div>
                    <p v-else-if="returnRequests.length === 0" class="rounded-3xl border border-stone-200 bg-white py-10 text-center text-sm text-stone-600">Abhi koi return request nahi hai.</p>
                    <ul v-else class="grid gap-3">
                        <li v-for="entry in returnRequests" :key="entry.id" class="grid gap-3 rounded-3xl border border-stone-200 bg-white p-4 shadow-sm sm:p-5">
                            <div class="flex flex-wrap items-start justify-between gap-2">
                                <div>
                                    <p class="font-bold text-stone-950">{{ entry.return_number }} · Order {{ entry.booking?.order_number ?? `#${entry.booking?.id}` }}</p>
                                    <p class="text-xs text-stone-600">{{ entry.customer?.name }} ({{ entry.customer?.phone }}) · Reason: <span class="capitalize">{{ entry.reason.replaceAll('_', ' ') }}</span></p>
                                </div>
                                <span class="rounded-full px-2.5 py-1 text-xs font-bold capitalize" :class="entry.status === 'rejected' ? 'bg-red-100 text-red-900' : entry.status === 'refunded' ? 'bg-emerald-100 text-emerald-900' : 'bg-amber-100 text-amber-950'">{{ entry.status }}</span>
                            </div>

                            <ul class="grid gap-1 rounded-xl bg-stone-50 p-3 text-sm text-stone-700">
                                <li v-for="item in entry.items" :key="item.id" class="flex flex-wrap justify-between gap-2">
                                    <span>{{ item.item_description }} × {{ item.quantity }}</span>
                                    <span class="text-xs text-stone-600">
                                        <template v-if="entry.status === 'received' || entry.status === 'refunded'">Restocked: {{ item.restocked_qty }} · Damaged: {{ item.damaged_qty }}</template>
                                        <template v-else>₹{{ formatInr(item.line_refund_amount) }}</template>
                                    </span>
                                </li>
                            </ul>

                            <p v-if="entry.customer_notes" class="text-xs text-stone-600"><b>Customer note:</b> {{ entry.customer_notes }}</p>
                            <div class="flex flex-wrap gap-4 text-xs text-stone-700">
                                <span>Requested refund: <b>₹{{ formatInr(entry.requested_refund_amount) }}</b></span>
                                <span>Order Paid: <b>₹{{ formatInr(entry.booking?.paid ?? 0) }}</b></span>
                                <span v-if="Number(entry.refunded_amount) > 0" class="font-bold text-emerald-900">Refunded: ₹{{ formatInr(entry.refunded_amount) }}</span>
                            </div>

                            <div class="flex flex-wrap gap-2">
                                <button v-if="entry.status === 'requested'" type="button" :disabled="saving" class="min-h-10 rounded-xl bg-emerald-800 px-3.5 text-xs font-bold text-white" @click="reviewReturn(entry, 'approve')">Approve</button>
                                <button v-if="entry.status === 'requested' || entry.status === 'approved'" type="button" :disabled="saving" class="min-h-10 rounded-xl border border-emerald-800 px-3.5 text-xs font-bold text-emerald-900" @click="openReceiveReturn(entry)">Receive & restock</button>
                                <button v-if="(entry.status === 'approved' || entry.status === 'received') && Number(entry.booking?.paid ?? 0) - Number(entry.booking?.refunded ?? 0) > 0" type="button" :disabled="saving" class="min-h-10 rounded-xl bg-amber-700 px-3.5 text-xs font-bold text-white" @click="openReturnRefund(entry)">Issue refund</button>
                                <button v-if="entry.status === 'requested' || entry.status === 'approved'" type="button" :disabled="saving" class="min-h-10 rounded-xl border border-red-200 px-3.5 text-xs font-bold text-red-800" @click="reviewReturn(entry, 'reject')">Reject</button>
                            </div>

                            <form v-if="receivingReturnId === entry.id" class="grid gap-3 rounded-2xl bg-stone-50 p-4" @submit.prevent="submitReceiveReturn(entry)">
                                <p class="text-xs font-bold">Har item mein batayein kitne healthy plants wapas stock mein add honge aur kitne damaged hain:</p>
                                <div v-for="item in entry.items" :key="item.id" class="grid gap-2 rounded-xl border bg-white p-3 sm:grid-cols-[1fr_7rem_7rem] sm:items-center">
                                    <span class="text-sm font-bold">{{ item.item_description }} (Qty: {{ item.quantity }})</span>
                                    <label class="grid gap-1 text-[11px] font-bold">Restock<input v-model.number="receiveForm.items[item.id].restocked_qty" type="number" min="0" :max="item.quantity" class="min-h-9 rounded-lg border px-2 text-sm font-normal"></label>
                                    <label class="grid gap-1 text-[11px] font-bold">Damaged<input v-model.number="receiveForm.items[item.id].damaged_qty" type="number" min="0" :max="item.quantity" class="min-h-9 rounded-lg border px-2 text-sm font-normal"></label>
                                </div>
                                <input v-model="receiveForm.manager_notes" placeholder="Inspection note (optional)" class="min-h-10 rounded-lg border bg-white px-3 text-sm">
                                <div class="flex gap-2">
                                    <button type="submit" :disabled="saving" class="min-h-10 flex-1 rounded-lg bg-emerald-800 text-sm font-bold text-white">{{ saving ? 'Saving…' : 'Confirm receive & update stock' }}</button>
                                    <button type="button" class="min-h-10 rounded-lg border bg-white px-3 text-sm font-bold" @click="receivingReturnId = null">Close</button>
                                </div>
                            </form>

                            <form v-if="refundingReturnId === entry.id" class="grid gap-2 rounded-2xl bg-amber-50 p-4 sm:grid-cols-2" @submit.prevent="submitReturnRefund(entry)">
                                <label class="grid gap-1 text-xs font-bold">Refund Amount (₹)<input v-model.number="refundReturnForm.amount" type="number" min="0.01" step="0.01" required class="min-h-10 rounded-lg border bg-white px-3 text-base font-normal"></label>
                                <label class="grid gap-1 text-xs font-bold">Method
                                    <select v-model="refundReturnForm.method" class="min-h-10 rounded-lg border bg-white px-3">
                                        <option v-if="entry.booking?.payment_method === 'razorpay'" value="razorpay">Razorpay Auto-Refund</option>
                                        <option value="cash">Cash</option>
                                        <option value="upi">UPI</option>
                                        <option value="bank_transfer">Bank transfer</option>
                                        <option value="other">Other</option>
                                    </select>
                                </label>
                                <label class="grid gap-1 text-xs font-bold sm:col-span-2">Notes<input v-model="refundReturnForm.notes" class="min-h-10 rounded-lg border bg-white px-3 text-sm font-normal"></label>
                                <div class="flex gap-2 sm:col-span-2">
                                    <button type="submit" :disabled="saving" class="min-h-10 flex-1 rounded-lg bg-emerald-800 font-bold text-white">{{ saving ? 'Refunding…' : 'Process refund' }}</button>
                                    <button type="button" class="min-h-10 rounded-lg border bg-white px-3 font-bold" @click="refundingReturnId = null">Close</button>
                                </div>
                            </form>
                        </li>
                    </ul>
                </section>

                <section
                    v-else-if="section === 'reports'"
                    class="grid content-start gap-5"
                >
                    <div class="flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
                        <div>
                            <h1 class="text-3xl font-bold">Sales reports</h1>
                            <p class="mt-1 text-sm text-stone-600">Delivered bookings, received payments aur customer-wise sales.</p>
                        </div><a
                            :href="reportExportUrl"
                            class="inline-flex min-h-12 items-center justify-center rounded-xl border border-emerald-800 px-4 font-bold text-emerald-900"
                        >Export CSV</a>
                    </div>
                    <form
                        class="grid gap-3 rounded-2xl border border-stone-200 bg-white p-4 sm:grid-cols-[1fr_1fr_auto] sm:items-end"
                        @submit.prevent="loadReport(1)"
                    ><label class="grid gap-1 text-xs font-bold">From<input
                                v-model="reportFrom"
                                type="date"
                                required
                                class="min-h-11 rounded-lg border px-3 text-base font-normal"
                            ></label><label class="grid gap-1 text-xs font-bold">To<input
                                v-model="reportTo"
                                type="date"
                                required
                                class="min-h-11 rounded-lg border px-3 text-base font-normal"
                            ></label><button
                            type="submit"
                            :disabled="loading"
                            class="min-h-11 rounded-lg bg-emerald-800 px-4 font-bold text-white"
                        >{{ loading ? 'Loading…' : 'Show report' }}</button></form>
                    <div
                        v-if="loading"
                        class="py-10 text-center text-stone-600"
                    >Report load ho rahi hai…</div>
                    <template v-else-if="report">
                        <div class="grid grid-cols-2 gap-3 xl:grid-cols-4">
                            <article class="rounded-2xl border bg-white p-4">
                                <p class="text-xs text-stone-600">Bookings</p>
                                <p class="mt-1 text-2xl font-bold">{{ report.data.summary.bookings_count }}</p>
                            </article>
                            <article class="rounded-2xl border bg-white p-4">
                                <p class="text-xs text-stone-600">Delivered sales</p>
                                <p class="mt-1 text-xl font-bold">₹{{ formatInr(report.data.summary.sales_revenue) }}</p>
                            </article>
                            <article class="rounded-2xl border bg-white p-4">
                                <p class="text-xs text-stone-600">Payments received</p>
                                <p class="mt-1 text-xl font-bold">₹{{ formatInr(report.data.summary.payments_received) }}</p>
                            </article>
                            <article class="rounded-2xl border bg-amber-50 p-4">
                                <p class="text-xs text-amber-900">Pending dues</p>
                                <p class="mt-1 text-xl font-bold text-amber-950">₹{{ formatInr(report.data.summary.pending_dues) }}</p>
                            </article>
                        </div>
                        <div class="grid gap-4 xl:grid-cols-2">
                            <section class="grid gap-3 rounded-2xl border bg-white p-4">
                                <h2 class="font-bold">Top-selling items</h2>
                                <p
                                    v-if="report.data.top_products.length === 0"
                                    class="text-sm text-stone-600"
                                >Selected dates mein deliveries nahi hain.</p>
                                <ul
                                    v-else
                                    class="grid gap-2"
                                >
                                    <li
                                        v-for="product in report.data.top_products"
                                        :key="product.item_description"
                                        class="flex justify-between gap-3 border-b pb-2 text-sm last:border-0"
                                    ><span>{{ product.item_description }}</span><b>{{ product.quantity_sold }} sold · ₹{{ formatInr(product.sales_total) }}</b></li>
                                </ul>
                            </section>
                            <section class="grid gap-3 rounded-2xl border bg-white p-4">
                                <h2 class="font-bold">Bookings per month</h2>
                                <p
                                    v-if="report.data.monthly_bookings.length === 0"
                                    class="text-sm text-stone-600"
                                >Is date range mein bookings nahi hain.</p>
                                <ul
                                    v-else
                                    class="grid grid-cols-2 gap-2 sm:grid-cols-3"
                                >
                                    <li
                                        v-for="month in report.data.monthly_bookings"
                                        :key="month.month"
                                        class="rounded-xl bg-stone-50 p-3 text-sm"
                                    >
                                        <p>{{ month.month }}</p><b>{{ month.bookings_count }} bookings</b>
                                    </li>
                                </ul>
                            </section>
                        </div>
                        <section class="grid gap-3 rounded-2xl border bg-white p-4">
                            <div>
                                <h2 class="font-bold">Customer-wise delivered sales</h2>
                                <p class="text-xs text-stone-600">Kaunse customer ne kaunsa item aur kitni quantity li.</p>
                            </div>
                            <p
                                v-if="report.data.sales.length === 0"
                                class="py-5 text-center text-sm text-stone-600"
                            >Sales data nahi hai.</p>
                            <ul
                                v-else
                                class="grid gap-3"
                            >
                                <li
                                    v-for="booking in report.data.sales"
                                    :key="booking.id"
                                    class="grid gap-2 rounded-xl border border-stone-100 p-3"
                                >
                                    <div class="flex flex-wrap justify-between gap-1"><span><b>{{ booking.customer.name }}</b> · {{ booking.customer.phone }}</span><span class="text-xs text-stone-500">{{ booking.delivered_at?.slice(0, 10) }}</span></div>
                                    <ul class="grid gap-1 text-sm text-stone-600">
                                        <li
                                            v-for="line in booking.lines"
                                            :key="line.id"
                                        >{{ line.item_description }} · {{ line.quantity }} × ₹{{ formatInr(line.rate) }} = ₹{{ formatInr(line.line_total) }}</li>
                                    </ul>
                                    <p class="text-sm font-bold">Total ₹{{ formatInr(booking.total) }} · Paid ₹{{ formatInr(booking.paid) }} · Due ₹{{ formatInr(booking.due) }}</p>
                                </li>
                            </ul>
                            <nav
                                v-if="report.meta.last_page > 1"
                                class="flex justify-between border-t pt-3"
                            ><span class="text-xs">Page {{ report.meta.current_page }} of {{ report.meta.last_page }}</span>
                                <div class="flex gap-2"><button
                                        type="button"
                                        :disabled="reportPage <= 1"
                                        class="min-h-10 rounded-lg border px-3 text-xs font-bold"
                                        @click="loadReport(reportPage - 1)"
                                    >Previous</button><button
                                        type="button"
                                        :disabled="reportPage >= report.meta.last_page"
                                        class="min-h-10 rounded-lg border px-3 text-xs font-bold"
                                        @click="loadReport(reportPage + 1)"
                                    >Next</button></div>
                            </nav>
                        </section>
                        <section class="grid gap-3 rounded-2xl border bg-white p-4">
                            <h2 class="font-bold">Low stock (5 or less available)</h2>
                            <p
                                v-if="report.data.low_stock.length === 0"
                                class="text-sm text-stone-600"
                            >Abhi low stock item nahi hai.</p>
                            <ul
                                v-else
                                class="grid gap-2 sm:grid-cols-2"
                            >
                                <li
                                    v-for="item in report.data.low_stock"
                                    :key="item.id"
                                    class="flex justify-between gap-2 rounded-xl bg-stone-50 p-3 text-sm"
                                ><span>{{ item.variety.name }} · {{ item.type === 'plant' ? item.age_label : 'Budwood' }}</span><b>{{ item.available_stock }} available</b></li>
                            </ul>
                        </section>
                    </template>
                </section>

                <section
                    v-else-if="section === 'settings'"
                    class="grid content-start gap-5"
                >
                    <div>
                        <h1 class="text-3xl font-bold">Store settings</h1>
                        <p class="mt-1 text-sm text-stone-600">Apne public storefront par online ordering, self-pickup, home delivery aur payment options control karein.</p>
                    </div>
                    <div
                        v-if="loading && !storeSettingsLoaded"
                        class="py-10 text-center text-stone-600"
                    >Store settings load ho rahi hain…</div>
                    <form
                        v-else
                        class="grid max-w-2xl gap-5 rounded-3xl border border-stone-200 bg-white p-5 shadow-sm"
                        @submit.prevent="saveStoreSettings"
                    >
                        <label class="flex min-h-11 items-center justify-between gap-3 rounded-2xl border border-stone-200 p-4">
                            <span>
                                <b class="block text-sm text-stone-950">Online Cart & Checkout ON karein</b>
                                <span class="text-xs text-stone-600">Public page par buyers seedha cart mein item add karke order place kar sakenge.</span>
                            </span>
                            <input v-model="storeSettingsForm.online_orders_enabled" type="checkbox" class="size-5 shrink-0">
                        </label>

                        <div class="grid gap-3 rounded-2xl border border-stone-200 p-4">
                            <p class="text-sm font-bold text-stone-950">Delivery / Pickup Options</p>
                            <label class="flex min-h-10 items-center gap-2.5 text-sm font-semibold">
                                <input v-model="storeSettingsForm.pickup_enabled" type="checkbox" class="size-5">
                                Self-Pickup from Nursery allow karein
                            </label>
                            <label class="flex min-h-10 items-center gap-2.5 text-sm font-semibold">
                                <input v-model="storeSettingsForm.delivery_enabled" type="checkbox" class="size-5">
                                Home Delivery allow karein
                            </label>
                            <label
                                v-if="storeSettingsForm.delivery_enabled"
                                class="grid gap-1 text-xs font-bold text-stone-700 sm:max-w-xs"
                            >
                                Delivery fee (₹) — Free ke liye 0 rakhein
                                <input
                                    v-model.number="storeSettingsForm.delivery_fee"
                                    type="number"
                                    min="0"
                                    step="0.01"
                                    class="min-h-11 rounded-xl border border-stone-300 px-3 text-base font-normal"
                                >
                            </label>
                        </div>

                        <div class="grid gap-3 rounded-2xl border border-stone-200 p-4">
                            <p class="text-sm font-bold text-stone-950">Payment Methods</p>
                            <label class="flex min-h-10 items-center gap-2.5 text-sm font-semibold">
                                <input v-model="storeSettingsForm.cod_enabled" type="checkbox" class="size-5">
                                Cash on Delivery / Pay at Nursery (COD)
                            </label>
                            <div class="grid gap-2 rounded-2xl bg-stone-50 p-3.5 text-xs text-stone-600">
                                <label class="flex min-h-10 items-center gap-2.5 text-sm font-semibold text-stone-900">
                                    <input v-model="storeSettingsForm.razorpay_enabled" type="checkbox" class="size-5">
                                    Razorpay Online Payment (UPI · Card · NetBanking)
                                </label>
                                <div v-if="storeSettingsForm.razorpay_enabled" class="grid gap-2 pt-1">
                                    <label class="grid gap-1 font-bold text-stone-700">
                                        Razorpay Key ID
                                        <input v-model="storeSettingsForm.razorpay_key_id" type="text" placeholder="rzp_live_... ya rzp_test_..." class="min-h-10 rounded-lg border bg-white px-3 text-sm font-normal">
                                    </label>
                                    <label class="grid gap-1 font-bold text-stone-700">
                                        Razorpay Key Secret {{ storeSettingsForm.has_razorpay_key_secret ? '(Saved — badalne ke liye naya daalein)' : '' }}
                                        <input v-model="storeSettingsForm.razorpay_key_secret" type="password" autocomplete="new-password" placeholder="••••••••" class="min-h-10 rounded-lg border bg-white px-3 text-sm font-normal">
                                    </label>
                                    <label class="grid gap-1 font-bold text-stone-700">
                                        Razorpay Webhook Secret {{ storeSettingsForm.has_razorpay_webhook_secret ? '(Saved)' : '(Optional)' }}
                                        <input v-model="storeSettingsForm.razorpay_webhook_secret" type="password" autocomplete="new-password" placeholder="••••••••" class="min-h-10 rounded-lg border bg-white px-3 text-sm font-normal">
                                    </label>
                                    <div v-if="storeSettingsForm.webhook_url" class="rounded-lg border border-stone-200 bg-white p-2.5">
                                        <p class="font-bold text-stone-700">Webhook URL (Razorpay Dashboard mein paste karein):</p>
                                        <code class="mt-1 block break-all text-[11px] text-emerald-900">{{ storeSettingsForm.webhook_url }}</code>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div class="grid gap-3 rounded-2xl border border-stone-200 p-4">
                            <p class="text-sm font-bold text-stone-950">Welcome Discount (New Registered Customers)</p>
                            <label class="flex min-h-10 items-center gap-2.5 text-sm font-semibold">
                                <input v-model="storeSettingsForm.welcome_discount_enabled" type="checkbox" class="size-5">
                                Naye account ke 1st online order par Welcome Discount dein
                            </label>
                            <div v-if="storeSettingsForm.welcome_discount_enabled" class="grid gap-3 sm:grid-cols-3">
                                <label class="grid gap-1 text-xs font-bold text-stone-700">
                                    Discount %
                                    <input
                                        v-model.number="storeSettingsForm.welcome_discount_percent"
                                        type="number"
                                        min="1"
                                        max="90"
                                        step="1"
                                        class="min-h-10 rounded-xl border border-stone-300 px-3 text-sm font-normal"
                                    >
                                </label>
                                <label class="grid gap-1 text-xs font-bold text-stone-700">
                                    Max cap (₹, optional)
                                    <input
                                        v-model.number="storeSettingsForm.welcome_discount_max_amount"
                                        type="number"
                                        min="1"
                                        step="1"
                                        placeholder="200"
                                        class="min-h-10 rounded-xl border border-stone-300 px-3 text-sm font-normal"
                                    >
                                </label>
                                <label class="grid gap-1 text-xs font-bold text-stone-700">
                                    Min order (₹)
                                    <input
                                        v-model.number="storeSettingsForm.welcome_discount_min_order"
                                        type="number"
                                        min="0"
                                        step="1"
                                        class="min-h-10 rounded-xl border border-stone-300 px-3 text-sm font-normal"
                                    >
                                </label>
                            </div>
                        </div>

                        <button
                            type="submit"
                            :disabled="saving"
                            class="min-h-12 justify-self-start rounded-xl bg-emerald-800 px-6 font-bold text-white disabled:opacity-50"
                        >{{ saving ? 'Saving…' : 'Save store settings' }}</button>
                    </form>

                    <section v-if="storeSettingsLoaded" class="grid max-w-2xl gap-4 rounded-3xl border border-stone-200 bg-white p-5 shadow-sm">
                        <div class="flex flex-wrap items-center justify-between gap-3">
                            <div>
                                <h2 class="text-lg font-bold text-stone-950">Coupon Codes (Signed-In Customers Only)</h2>
                                <p class="text-xs text-stone-600">Buyers ko account banane aur repeat orders ke liye promo codes dein.</p>
                            </div>
                            <button
                                type="button"
                                class="min-h-10 rounded-xl bg-stone-900 px-4 text-xs font-bold text-white"
                                @click="openCouponForm()"
                            >+ Add coupon</button>
                        </div>

                        <form v-if="couponFormOpen" class="grid gap-3 rounded-2xl border border-emerald-200 bg-emerald-50/40 p-4" @submit.prevent="saveCoupon">
                            <div class="grid gap-3 sm:grid-cols-2">
                                <label class="grid gap-1 text-xs font-bold text-stone-800">
                                    Coupon Code *
                                    <input v-model="couponForm.code" type="text" required maxlength="40" placeholder="e.g. APPLE15" class="min-h-10 rounded-xl border border-stone-300 bg-white px-3 text-sm uppercase">
                                </label>
                                <label class="grid gap-1 text-xs font-bold text-stone-800">
                                    Offer Title (optional)
                                    <input v-model="couponForm.title" type="text" maxlength="120" placeholder="Monsoon Special 15% Off" class="min-h-10 rounded-xl border border-stone-300 bg-white px-3 text-sm font-normal">
                                </label>
                            </div>
                            <div class="grid gap-3 sm:grid-cols-3">
                                <label class="grid gap-1 text-xs font-bold text-stone-800">
                                    Discount Type
                                    <select v-model="couponForm.discount_type" class="min-h-10 rounded-xl border border-stone-300 bg-white px-3 text-sm font-normal">
                                        <option value="percent">Percentage (%)</option>
                                        <option value="fixed">Flat Amount (₹)</option>
                                    </select>
                                </label>
                                <label class="grid gap-1 text-xs font-bold text-stone-800">
                                    Value ({{ couponForm.discount_type === 'percent' ? '%' : '₹' }}) *
                                    <input v-model.number="couponForm.discount_value" type="number" required min="1" :max="couponForm.discount_type === 'percent' ? 90 : 100000" step="1" class="min-h-10 rounded-xl border border-stone-300 bg-white px-3 text-sm font-normal">
                                </label>
                                <label v-if="couponForm.discount_type === 'percent'" class="grid gap-1 text-xs font-bold text-stone-800">
                                    Max cap (₹, optional)
                                    <input v-model.number="couponForm.max_discount_amount" type="number" min="1" step="1" placeholder="200" class="min-h-10 rounded-xl border border-stone-300 bg-white px-3 text-sm font-normal">
                                </label>
                            </div>
                            <div class="grid gap-3 sm:grid-cols-4">
                                <label class="grid gap-1 text-xs font-bold text-stone-800">
                                    Min order (₹)
                                    <input v-model.number="couponForm.min_order_amount" type="number" min="0" step="1" class="min-h-10 rounded-xl border border-stone-300 bg-white px-3 text-sm font-normal">
                                </label>
                                <label class="grid gap-1 text-xs font-bold text-stone-800">
                                    Total uses limit
                                    <input v-model.number="couponForm.usage_limit" type="number" min="1" placeholder="Unlimited" class="min-h-10 rounded-xl border border-stone-300 bg-white px-3 text-sm font-normal">
                                </label>
                                <label class="grid gap-1 text-xs font-bold text-stone-800">
                                    Per-user limit
                                    <input v-model.number="couponForm.per_user_limit" type="number" min="1" placeholder="1" class="min-h-10 rounded-xl border border-stone-300 bg-white px-3 text-sm font-normal">
                                </label>
                                <label class="grid gap-1 text-xs font-bold text-stone-800">
                                    Expiry date
                                    <input v-model="couponForm.expires_at" type="date" class="min-h-10 rounded-xl border border-stone-300 bg-white px-3 text-sm font-normal">
                                </label>
                            </div>
                            <label class="flex items-center gap-2 text-xs font-bold text-stone-800">
                                <input v-model="couponForm.is_active" type="checkbox" class="size-4">
                                Active (customers apply kar sakte hain)
                            </label>
                            <div class="flex gap-2">
                                <button type="submit" :disabled="saving" class="min-h-10 rounded-xl bg-emerald-800 px-4 text-xs font-bold text-white disabled:opacity-50">{{ saving ? 'Saving…' : editingCouponId ? 'Update coupon' : 'Create coupon' }}</button>
                                <button type="button" class="min-h-10 rounded-xl border border-stone-300 bg-white px-4 text-xs font-bold text-stone-700" @click="couponFormOpen = false">Cancel</button>
                            </div>
                        </form>

                        <p v-if="coupons.length === 0" class="py-4 text-center text-xs text-stone-500">Abhi koi coupon code nahi banaya gaya hai.</p>
                        <ul v-else class="grid gap-2.5">
                            <li v-for="coupon in coupons" :key="coupon.id" class="flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-stone-200 p-3.5 text-xs">
                                <div class="grid gap-0.5">
                                    <div class="flex items-center gap-2">
                                        <span class="rounded-lg bg-stone-900 px-2.5 py-0.5 font-mono text-xs font-bold text-white">{{ coupon.code }}</span>
                                        <span class="font-bold text-emerald-900">{{ coupon.offer_label }}</span>
                                        <span class="rounded-full px-2 py-0.5 text-[10px] font-bold" :class="coupon.is_active ? 'bg-emerald-100 text-emerald-900' : 'bg-stone-200 text-stone-700'">{{ coupon.is_active ? 'Active' : 'Paused' }}</span>
                                    </div>
                                    <p class="text-stone-600">
                                        <span v-if="coupon.title">{{ coupon.title }} · </span>
                                        Min ₹{{ formatInr(coupon.min_order_amount) }} · Used {{ coupon.used_count }}{{ coupon.usage_limit ? ` / ${coupon.usage_limit}` : '' }}
                                        <span v-if="coupon.expires_at"> · Exp {{ coupon.expires_at }}</span>
                                    </p>
                                </div>
                                <div class="flex flex-wrap gap-1.5">
                                    <button type="button" :disabled="saving" class="min-h-8 rounded-lg border border-stone-300 px-2.5 font-bold" @click="openCouponForm(coupon)">Edit</button>
                                    <button type="button" :disabled="saving" class="min-h-8 rounded-lg border border-stone-300 px-2.5 font-bold" @click="toggleCouponActive(coupon)">{{ coupon.is_active ? 'Pause' : 'Activate' }}</button>
                                    <button type="button" :disabled="saving" class="min-h-8 rounded-lg border border-red-200 px-2.5 font-bold text-red-700" @click="deleteCoupon(coupon)">Delete</button>
                                </div>
                            </li>
                        </ul>
                    </section>
                </section>
            </main>
        </div>

        <div
            v-if="customerDetail"
            class="fixed inset-0 z-50 grid place-items-end bg-stone-950/50 p-0 backdrop-blur-[2px] sm:place-items-center sm:p-4"
            @click.self="closeCustomerHistory"
            @keydown.esc.window="closeCustomerHistory"
        >
            <section
                role="dialog"
                aria-modal="true"
                aria-labelledby="customer-history-title"
                class="grid max-h-[88vh] w-full max-w-xl gap-4 overflow-y-auto overscroll-contain rounded-t-3xl bg-white p-5 shadow-2xl sm:rounded-3xl"
            >
                <header class="flex items-start justify-between gap-4 border-b border-stone-200 pb-3">
                    <div>
                        <h2 id="customer-history-title" class="text-xl font-extrabold">{{ customerDetail.name }} · Booking history</h2>
                        <p class="mt-1 text-sm text-stone-600">{{ customerDetail.phone }}</p>
                    </div>
                    <button
                        type="button"
                        aria-label="Close booking history"
                        class="grid size-11 shrink-0 place-items-center rounded-full border border-stone-300 text-2xl leading-none text-stone-700"
                        @click="closeCustomerHistory"
                    >×</button>
                </header>

                <div v-if="customerDetailLoading" class="py-8 text-center text-sm text-stone-600" role="status">
                    Booking history load ho rahi hai…
                </div>
                <div v-else-if="customerDetailError" class="grid gap-3 rounded-xl bg-red-50 p-4 text-sm text-red-900" role="alert">
                    <p>{{ customerDetailError }}</p>
                    <button
                        type="button"
                        class="min-h-11 justify-self-start rounded-lg border border-red-300 px-4 font-bold"
                        @click="retryCustomerHistory"
                    >Dobara try karein</button>
                </div>
                <p
                    v-else-if="!customerDetail.bookings?.length"
                    class="rounded-xl bg-stone-50 px-4 py-8 text-center text-sm text-stone-600"
                >Abhi is customer ki booking history nahi hai.</p>
                <ul v-else class="grid gap-3">
                    <li
                        v-for="booking in customerDetail.bookings"
                        :key="booking.id"
                        class="grid gap-3 rounded-2xl border border-stone-200 p-4"
                    >
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <b>Booking #{{ booking.id }} · {{ booking.booking_date }}</b>
                            <span class="rounded-full bg-stone-100 px-3 py-1 text-xs font-bold capitalize">{{ booking.status }}</span>
                        </div>
                        <ul v-if="booking.lines?.length" class="grid gap-1 text-sm text-stone-600">
                            <li v-for="line in booking.lines" :key="line.id">
                                {{ line.item_description }} · {{ line.quantity }} × ₹{{ formatInr(line.rate) }}
                            </li>
                        </ul>
                        <div class="grid grid-cols-3 gap-2 text-xs">
                            <p class="rounded-lg bg-stone-50 p-2">Total<b class="mt-1 block">₹{{ formatInr(booking.total) }}</b></p>
                            <p class="rounded-lg bg-emerald-50 p-2">Paid<b class="mt-1 block">₹{{ formatInr(booking.paid) }}</b></p>
                            <p class="rounded-lg bg-amber-50 p-2">Due<b class="mt-1 block">₹{{ formatInr(booking.due) }}</b></p>
                        </div>
                    </li>
                </ul>
            </section>
        </div>

        <div
            v-if="editingItemId !== null"
            class="fixed inset-0 z-40 grid place-items-end bg-stone-950/40 p-0 sm:place-items-center sm:p-4"
            @click.self="editingItemId = null"
        >
            <form
                class="grid w-full max-w-md gap-3 rounded-t-3xl bg-white p-5 sm:rounded-3xl"
                @submit.prevent="updateItem(items.find((item) => item.id === editingItemId)!)"
            >
                <h2 class="text-xl font-bold">Edit price & stock</h2><label class="grid gap-1 text-xs font-bold">Price<input
                        v-model.number="itemEditForm.price"
                        type="number"
                        min="0.01"
                        step="0.01"
                        required
                        class="min-h-11 rounded-lg border px-3 text-base font-normal"
                    ></label><label class="grid gap-1 text-xs font-bold">Physical stock<input
                        v-model.number="itemEditForm.stock"
                        type="number"
                        min="0"
                        required
                        class="min-h-11 rounded-lg border px-3 text-base font-normal"
                    ></label>
                <p class="text-xs text-stone-600">Reserved stock is {{items.find((item) => item.id === editingItemId)?.reserved_stock ?? 0}}; physical stock cannot be lower.</p>
                <section class="grid gap-2 rounded-xl border border-stone-200 bg-stone-50 p-3">
                    <p class="text-xs font-bold">Public catalogue photo</p>
                    <img v-if="(itemEditImagePreview || (items.find((item) => item.id === editingItemId)?.image_url && !removeItemImage)) && !editPhotoBroken" :src="itemEditImagePreview || items.find((item) => item.id === editingItemId)?.image_url || ''" alt="Current item photo" class="aspect-[4/3] w-full rounded-xl object-cover" @error="editPhotoBroken = true">
                    <div v-else-if="editPhotoBroken && (itemEditImagePreview || items.find((item) => item.id === editingItemId)?.image_url)" class="grid aspect-[4/3] w-full place-content-center justify-items-center gap-2 rounded-xl bg-emerald-50 text-emerald-900 sm:max-w-xs" role="img" aria-label="Current item photo load nahi hui"><span class="text-5xl" aria-hidden="true">{{ items.find((item) => item.id === editingItemId)?.type === 'budwood' ? '🪴' : '🌱' }}</span><span class="rounded-full bg-white/80 px-3 py-1 text-xs font-semibold">Photo load nahi hui</span></div>
                    <label class="grid gap-1 text-xs font-semibold">{{ itemEditImage || items.find((item) => item.id === editingItemId)?.image_url ? 'Replace photo' : 'Add photo' }}
                        <input ref="itemEditImageInput" type="file" accept="image/jpeg,image/png,image/webp" class="min-h-11 rounded-lg border border-stone-300 bg-white p-2 text-sm font-normal" @change="setItemImage($event, true)">
                    </label>
                    <button v-if="itemEditImage || (items.find((item) => item.id === editingItemId)?.image_url && !removeItemImage)" type="button" class="min-h-10 justify-self-start text-xs font-bold text-red-800 underline" @click="removeEditingPhoto">Remove photo</button>
                    <button v-else-if="removeItemImage" type="button" class="min-h-10 justify-self-start text-xs font-bold text-emerald-800 underline" @click="keepExistingPhoto">Keep current photo</button>
                    <p class="text-[11px] text-stone-500">JPG, PNG, ya WebP · maximum 2 MB</p>
                </section>
                <label class="flex min-h-11 items-center gap-2 text-sm font-bold"><input
                        v-model="itemEditForm.is_active"
                        type="checkbox"
                        class="size-5"
                    > Show on public page when available</label>
                <div class="grid grid-cols-2 gap-2"><button
                        type="submit"
                        :disabled="saving"
                        class="min-h-12 rounded-xl bg-emerald-800 font-bold text-white"
                    >{{ saving ? 'Saving…' : 'Save changes' }}</button><button
                        type="button"
                        class="min-h-12 rounded-xl border font-bold"
                        @click="editingItemId = null"
                    >Cancel</button></div>
            </form>
        </div>
    </div>
</template>
