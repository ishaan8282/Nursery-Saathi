export interface RazorpayCheckoutPayload {
    key_id: string;
    order_id: string;
    amount_paise: number;
    currency: string;
    name: string;
    description: string;
    prefill?: { name?: string; contact?: string };
}

export interface RazorpaySuccessResponse {
    razorpay_order_id: string;
    razorpay_payment_id: string;
    razorpay_signature: string;
}

interface RazorpayInstance {
    open(): void;
}

interface RazorpayConstructor {
    new (options: Record<string, unknown>): RazorpayInstance;
}

declare global {
    interface Window {
        Razorpay?: RazorpayConstructor;
    }
}

let scriptPromise: Promise<void> | null = null;

function loadRazorpayScript(): Promise<void> {
    if (window.Razorpay) {
        return Promise.resolve();
    }

    if (scriptPromise) {
        return scriptPromise;
    }

    scriptPromise = new Promise((resolve, reject) => {
        const script = document.createElement('script');
        script.src = 'https://checkout.razorpay.com/v1/checkout.js';
        script.async = true;
        script.onload = () => resolve();
        script.onerror = () => {
            scriptPromise = null;
            reject(new Error('Razorpay checkout script load nahi ho payi.'));
        };
        document.head.appendChild(script);
    });

    return scriptPromise;
}

export async function openRazorpayCheckout(payload: RazorpayCheckoutPayload): Promise<RazorpaySuccessResponse> {
    await loadRazorpayScript();

    const Razorpay = window.Razorpay;

    if (!Razorpay) {
        throw new Error('Razorpay available nahi hai.');
    }

    return new Promise((resolve, reject) => {
        let settled = false;

        const instance = new Razorpay({
            key: payload.key_id,
            amount: payload.amount_paise,
            currency: payload.currency,
            name: payload.name,
            description: payload.description,
            order_id: payload.order_id,
            prefill: payload.prefill ?? {},
            theme: { color: '#065f46' },
            handler: (response: RazorpaySuccessResponse) => {
                settled = true;
                resolve(response);
            },
            modal: {
                ondismiss: () => {
                    if (!settled) {
                        reject(new Error('Payment complete hone se pehle popup band ho gaya. Aap Retry Payment ya My Orders se pay kar sakte hain.'));
                    }
                },
            },
        });

        instance.open();
    });
}
