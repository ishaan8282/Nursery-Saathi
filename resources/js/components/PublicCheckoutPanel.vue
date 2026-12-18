<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import {
    formatInrValue,
    type CheckoutFormState,
    type CheckoutPreviewData,
    type CheckoutStoreOptions,
    type NurseryOffers,
} from '../checkout';

const props = withDefaults(defineProps<{
    formId: string;
    form: CheckoutFormState;
    store: CheckoutStoreOptions | null;
    subtotal: string | number;
    isLoggedIn: boolean;
    preview: CheckoutPreviewData | null;
    previewLoading?: boolean;
    showScheduleFields?: boolean;
}>(), {
    previewLoading: false,
    showScheduleFields: true,
});

const emit = defineEmits<{
    submit: [];
    openAuth: [mode: 'login' | 'register'];
    refreshPreview: [couponCode?: string];
}>();

const couponDraft = ref(props.form.coupon_code);

watch(() => props.form.coupon_code, (next) => {
    couponDraft.value = next;
});

const offers = computed<NurseryOffers>(() => props.preview?.offers ?? props.store?.offers ?? {
    welcome_discount: { enabled: false, percent: '10.00', max_amount: '200.00', min_order: '0.00', label: null },
    coupons: [],
});

const welcomeOffer = computed(() => offers.value.welcome_discount);
const availableCoupons = computed(() => offers.value.coupons ?? []);

const displayDeliveryFee = computed(() => {
    if (props.preview) return Number(props.preview.delivery_fee);

    return props.form.fulfillment_type === 'delivery' ? Number(props.store?.delivery_fee ?? 0) : 0;
});

const displayDiscount = computed(() => Number(props.preview?.discount_amount ?? 0));

const displayTotal = computed(() => {
    if (props.preview) return Number(props.preview.total);

    return Math.max(0, Number(props.subtotal) + displayDeliveryFee.value - displayDiscount.value);
});

function applyCouponCode(code?: string): void {
    const normalized = (code ?? couponDraft.value).trim().toUpperCase();
    props.form.coupon_code = normalized;
    couponDraft.value = normalized;
    emit('refreshPreview', normalized);
}

function clearCoupon(): void {
    props.form.coupon_code = '';
    couponDraft.value = '';
    emit('refreshPreview', '');
}

function onToggleCreateAccount(): void {
    if (!props.form.create_account) {
        props.form.password = '';
        props.form.password_confirmation = '';
    }
    emit('refreshPreview', props.form.coupon_code);
}
</script>

<template>
    <form :id="formId" class="grid min-w-0 gap-4" @submit.prevent="emit('submit')">
        <div
            v-if="!isLoggedIn"
            class="grid min-w-0 gap-2 rounded-2xl border border-amber-200 bg-amber-50 p-3.5 text-xs text-amber-950"
        >
            <div class="flex items-start justify-between gap-3">
                <div class="grid min-w-0 gap-1">
                    <p class="font-extrabold">
                        {{ welcomeOffer.enabled && welcomeOffer.label
                            ? `Account Offer: ${welcomeOffer.label} + Member Coupons`
                            : 'Guest Checkout Allowed · Unlock Member Coupons & Tracking' }}
                    </p>
                    <p class="leading-5 text-amber-900">
                        You can place this order as a guest, or sign in / create an account below to unlock discounts, promo coupons, and easy order tracking.
                    </p>
                </div>
                <button
                    type="button"
                    class="shrink-0 rounded-lg bg-white px-3 py-1.5 text-xs font-bold text-emerald-900 ring-1 ring-amber-300 transition hover:bg-amber-100"
                    @click="emit('openAuth', 'login')"
                >Sign In</button>
            </div>
        </div>

        <label class="grid min-w-0 gap-1 text-xs font-bold text-stone-800">
            Full name *
            <input
                v-model="form.customer_name"
                type="text"
                required
                maxlength="255"
                placeholder="e.g. Ramesh Thakur"
                class="min-h-11 w-full min-w-0 rounded-xl border border-stone-300 px-3 text-base font-normal"
            >
        </label>

        <div class="grid grid-cols-1 gap-3">
            <label class="grid min-w-0 gap-1 text-xs font-bold text-stone-800">
                Phone / WhatsApp *
                <input
                    v-model="form.customer_phone"
                    type="tel"
                    required
                    maxlength="30"
                    placeholder="10-digit mobile number"
                    class="min-h-11 w-full min-w-0 rounded-xl border border-stone-300 px-3 text-base font-normal"
                >
            </label>
            <label class="grid min-w-0 gap-1 text-xs font-bold text-stone-800">
                Email (optional)
                <input
                    v-model="form.customer_email"
                    type="email"
                    maxlength="255"
                    placeholder="you@example.com"
                    class="min-h-11 w-full min-w-0 rounded-xl border border-stone-300 px-3 text-base font-normal"
                >
            </label>
        </div>

        <div class="grid min-w-0 gap-2">
            <p class="text-xs font-bold text-stone-800">Fulfillment Method *</p>
            <div class="grid grid-cols-2 gap-2">
                <button
                    v-if="store?.pickup_enabled"
                    type="button"
                    class="grid min-w-0 gap-0.5 rounded-xl border p-3 text-left transition"
                    :class="form.fulfillment_type === 'pickup' ? 'border-emerald-800 bg-emerald-50' : 'border-stone-300 bg-white'"
                    @click="form.fulfillment_type = 'pickup'; emit('refreshPreview', form.coupon_code)"
                >
                    <span class="text-sm font-bold text-stone-950">Self-Pickup</span>
                    <span class="text-xs text-stone-600">Pick up at nursery · Free</span>
                </button>
                <button
                    v-if="store?.delivery_enabled"
                    type="button"
                    class="grid min-w-0 gap-0.5 rounded-xl border p-3 text-left transition"
                    :class="form.fulfillment_type === 'delivery' ? 'border-emerald-800 bg-emerald-50' : 'border-stone-300 bg-white'"
                    @click="form.fulfillment_type = 'delivery'; emit('refreshPreview', form.coupon_code)"
                >
                    <span class="text-sm font-bold text-stone-950">Home Delivery</span>
                    <span class="text-xs text-stone-600">{{ Number(store.delivery_fee) > 0 ? `₹${formatInrValue(store.delivery_fee)} delivery fee` : 'Free delivery' }}</span>
                </button>
            </div>
        </div>

        <label
            v-if="form.fulfillment_type === 'delivery'"
            class="grid min-w-0 gap-1 text-xs font-bold text-stone-800"
        >
            Delivery address *
            <textarea
                v-model="form.shipping_address"
                rows="3"
                required
                maxlength="1000"
                placeholder="House/Village, Street, City, State, PIN code, and landmark"
                class="w-full min-w-0 rounded-xl border border-stone-300 px-3 py-2 text-base font-normal"
            ></textarea>
        </label>

        <template v-if="showScheduleFields">
            <label class="grid min-w-0 gap-1 text-xs font-bold text-stone-800">
                Preferred date (optional)
                <input
                    v-model="form.expected_delivery_date"
                    type="date"
                    class="min-h-11 w-full min-w-0 rounded-xl border border-stone-300 px-3 text-base font-normal"
                >
            </label>

            <label class="grid min-w-0 gap-1 text-xs font-bold text-stone-800">
                Order notes (optional)
                <textarea
                    v-model="form.requirement_notes"
                    rows="2"
                    maxlength="2000"
                    placeholder="Any special delivery or packing instructions"
                    class="w-full min-w-0 rounded-xl border border-stone-300 px-3 py-2 text-base font-normal"
                ></textarea>
            </label>
        </template>

        <div
            v-if="!isLoggedIn"
            class="grid min-w-0 gap-3 rounded-2xl border p-3.5 transition"
            :class="form.create_account ? 'border-emerald-700 bg-emerald-50/70' : 'border-stone-200 bg-stone-50'"
        >
            <label class="flex cursor-pointer items-start gap-2.5 text-xs">
                <input
                    v-model="form.create_account"
                    type="checkbox"
                    class="mt-0.5 size-4 shrink-0 accent-emerald-800"
                    @change="onToggleCreateAccount"
                >
                <span class="grid min-w-0 gap-0.5">
                    <b class="text-sm text-stone-950">Create an account with this order</b>
                    <span class="leading-5 text-stone-600">
                        {{ welcomeOffer.enabled && welcomeOffer.label
                            ? `Set a password to instantly unlock ${welcomeOffer.label}, apply future coupons, and track or return orders.`
                            : 'Set a password to apply member coupons and track, cancel, or return your orders anytime.' }}
                    </span>
                </span>
            </label>
            <div v-if="form.create_account" class="grid grid-cols-1 gap-2.5 sm:grid-cols-2">
                <label class="grid min-w-0 gap-1 text-xs font-bold text-stone-800">
                    Password (min 6 chars) *
                    <input
                        v-model="form.password"
                        type="password"
                        required
                        minlength="6"
                        autocomplete="new-password"
                        placeholder="At least 6 characters"
                        class="min-h-10 w-full min-w-0 rounded-xl border border-stone-300 bg-white px-3 text-sm font-normal"
                    >
                </label>
                <label class="grid min-w-0 gap-1 text-xs font-bold text-stone-800">
                    Confirm password *
                    <input
                        v-model="form.password_confirmation"
                        type="password"
                        required
                        minlength="6"
                        autocomplete="new-password"
                        placeholder="Re-enter password"
                        class="min-h-10 w-full min-w-0 rounded-xl border border-stone-300 bg-white px-3 text-sm font-normal"
                    >
                </label>
            </div>
        </div>

        <div class="grid min-w-0 gap-2 rounded-2xl border border-stone-200 bg-white p-3.5">
            <div class="flex items-center justify-between gap-2">
                <p class="text-xs font-bold text-stone-800">Coupon Code (Members Only)</p>
                <span
                    v-if="preview?.discount_type === 'coupon'"
                    class="rounded-full bg-emerald-100 px-2 py-0.5 text-[11px] font-bold text-emerald-900"
                >Applied</span>
                <span
                    v-else-if="preview?.discount_type === 'welcome'"
                    class="rounded-full bg-amber-100 px-2 py-0.5 text-[11px] font-bold text-amber-900"
                >Welcome Offer Active</span>
            </div>
            <div class="flex min-w-0 gap-2">
                <input
                    v-model="couponDraft"
                    type="text"
                    maxlength="40"
                    placeholder="Enter coupon code (e.g. SAVE15)"
                    class="min-h-10 w-full min-w-0 flex-1 rounded-xl border border-stone-300 px-3 text-sm uppercase"
                    @keyup.enter.prevent="applyCouponCode()"
                >
                <button
                    v-if="form.coupon_code && !preview?.coupon_error"
                    type="button"
                    class="min-h-10 shrink-0 rounded-xl border border-stone-300 px-3.5 text-xs font-bold text-stone-700"
                    @click="clearCoupon"
                >Remove</button>
                <button
                    v-else
                    type="button"
                    :disabled="previewLoading || !couponDraft.trim()"
                    class="min-h-10 shrink-0 rounded-xl bg-stone-900 px-4 text-xs font-bold text-white disabled:opacity-40"
                    @click="applyCouponCode()"
                >{{ previewLoading ? 'Checking…' : 'Apply' }}</button>
            </div>
            <p v-if="preview?.coupon_error" class="text-xs font-semibold text-red-700">
                {{ preview.coupon_error }}
            </p>
            <p v-else-if="preview?.discount_type === 'coupon'" class="text-xs font-semibold text-emerald-800">
                ✓ {{ preview.discount_label }} applied — you save ₹{{ formatInrValue(preview.discount_amount) }}!
            </p>
            <p v-else-if="preview?.discount_type === 'welcome'" class="text-xs font-semibold text-emerald-800">
                {{ preview.discount_label }} applied automatically — you save ₹{{ formatInrValue(preview.discount_amount) }}!
            </p>
            <div v-if="availableCoupons.length > 0" class="flex flex-wrap items-center gap-1.5 pt-0.5">
                <span class="text-[11px] font-semibold text-stone-500">Available:</span>
                <button
                    v-for="coupon in availableCoupons"
                    :key="coupon.code"
                    type="button"
                    class="rounded-lg border border-dashed border-emerald-400 bg-emerald-50 px-2 py-1 text-[11px] font-bold text-emerald-950 transition hover:bg-emerald-100"
                    :title="coupon.title ?? coupon.label"
                    @click="applyCouponCode(coupon.code)"
                >{{ coupon.code }} · {{ coupon.label }}</button>
            </div>
        </div>

        <div class="grid min-w-0 gap-2">
            <p class="text-xs font-bold text-stone-800">Payment Method *</p>
            <div class="grid grid-cols-1 gap-2 sm:grid-cols-2">
                <button
                    v-if="store?.razorpay_enabled"
                    type="button"
                    class="grid min-w-0 gap-0.5 rounded-xl border p-3 text-left transition"
                    :class="form.payment_method === 'razorpay' ? 'border-emerald-800 bg-emerald-50' : 'border-stone-300 bg-white'"
                    @click="form.payment_method = 'razorpay'"
                >
                    <span class="text-sm font-bold text-stone-950">Pay Online</span>
                    <span class="text-xs text-stone-600">UPI · Card · NetBanking</span>
                </button>
                <button
                    v-if="store?.cod_enabled"
                    type="button"
                    class="grid min-w-0 gap-0.5 rounded-xl border p-3 text-left transition"
                    :class="form.payment_method === 'cod' ? 'border-emerald-800 bg-emerald-50' : 'border-stone-300 bg-white'"
                    @click="form.payment_method = 'cod'"
                >
                    <span class="text-sm font-bold text-stone-950">{{ form.fulfillment_type === 'pickup' ? 'Pay at Nursery' : 'Cash on Delivery' }}</span>
                    <span class="text-xs text-stone-600">{{ form.fulfillment_type === 'pickup' ? 'Cash / UPI on pickup' : 'Cash / UPI on delivery' }}</span>
                </button>
            </div>
        </div>

        <div class="grid gap-1.5 rounded-2xl bg-emerald-50 p-4 text-sm">
            <div class="flex justify-between text-stone-700">
                <span>Items subtotal</span>
                <span>₹{{ formatInrValue(subtotal) }}</span>
            </div>
            <div v-if="displayDiscount > 0" class="flex justify-between font-bold text-emerald-800">
                <span>{{ preview?.discount_label ?? 'Discount' }}</span>
                <span>-₹{{ formatInrValue(displayDiscount) }}</span>
            </div>
            <div class="flex justify-between text-stone-700">
                <span>Delivery fee</span>
                <span>{{ displayDeliveryFee > 0 ? `₹${formatInrValue(displayDeliveryFee)}` : 'Free' }}</span>
            </div>
            <div class="flex justify-between border-t border-emerald-200 pt-2 text-base font-extrabold text-emerald-950">
                <span>Total payable</span>
                <span>₹{{ formatInrValue(displayTotal) }}</span>
            </div>
        </div>
    </form>
</template>
