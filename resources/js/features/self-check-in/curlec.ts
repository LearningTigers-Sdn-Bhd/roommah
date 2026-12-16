export type Order = {
    orderId: string;
    amount: number;
    currency: string;
    key: string;
};
type Proof = {
    razorpay_payment_id: string;
    razorpay_signature: string;
    razorpay_order_id: string;
};
declare global {
    interface Window {
        Razorpay?: new (options: {
            key: string;
            amount: number;
            currency: string;
            order_id: string;
            name: string;
            handler: (response: Proof) => void;
            modal: { ondismiss: () => void };
        }) => { open: () => void };
    }
}
export async function pay(order: Order, name: string) {
    if (!window.Razorpay)
        await new Promise<void>((resolve, reject) => {
            const script = document.createElement('script');
            script.src = 'https://checkout.razorpay.com/v1/checkout.js';
            script.referrerPolicy = 'no-referrer';
            script.onload = () => resolve();
            script.onerror = () => reject(new Error('Checkout unavailable'));
            document.head.append(script);
        });
    const Checkout = window.Razorpay;
    if (!Checkout) throw new Error('Checkout unavailable');
    return new Promise<Proof | null>((resolve) => {
        new Checkout({
            key: order.key,
            amount: order.amount,
            currency: order.currency,
            order_id: order.orderId,
            name,
            handler: resolve,
            modal: { ondismiss: () => resolve(null) },
        }).open();
    });
}
