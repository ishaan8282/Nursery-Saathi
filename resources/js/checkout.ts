export interface WelcomeOfferInfo {
    enabled: boolean;
    percent: string;
    max_amount: string | null;
    min_order: string;
    label: string | null;
}

export interface PublicCouponOffer {
    code: string;
    title: string | null;
    label: string;
    min_order_amount: string;
    expires_at: string | null;
}

export interface NurseryOffers {
    welcome_discount: WelcomeOfferInfo;
    coupons: PublicCouponOffer[];
}

export interface CheckoutPreviewData {
    subtotal: string;
    delivery_fee: string;
    discount_amount: string;
    discount_type: 'welcome' | 'coupon' | null;
    discount_label: string | null;
    coupon_code: string | null;
    coupon_error: string | null;
    welcome_eligible: boolean;
    welcome_discount_amount: string;
    total: string;
    offers?: NurseryOffers;
}

export interface CheckoutStoreOptions {
    pickup_enabled: boolean;
    delivery_enabled: boolean;
    delivery_fee: string;
    cod_enabled: boolean;
    razorpay_enabled?: boolean;
    offers?: NurseryOffers;
}

export interface CheckoutFormState {
    customer_name: string;
    customer_phone: string;
    customer_email: string;
    fulfillment_type: 'pickup' | 'delivery';
    shipping_address: string;
    expected_delivery_date: string;
    requirement_notes: string;
    payment_method: 'cod' | 'razorpay';
    coupon_code: string;
    create_account: boolean;
    password: string;
    password_confirmation: string;
}

export function createCheckoutFormState(): CheckoutFormState {
    return {
        customer_name: '',
        customer_phone: '',
        customer_email: '',
        fulfillment_type: 'pickup',
        shipping_address: '',
        expected_delivery_date: '',
        requirement_notes: '',
        payment_method: 'cod',
        coupon_code: '',
        create_account: false,
        password: '',
        password_confirmation: '',
    };
}

export function formatInrValue(amount: string | number): string {
    return new Intl.NumberFormat('en-IN', { maximumFractionDigits: 2 }).format(Number(amount));
}
