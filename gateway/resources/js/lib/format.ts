import type { InvoiceStatus } from './api';

export const statusLabel: Record<InvoiceStatus, string> = {
    pending: 'Awaiting payment',
    partially_paid: 'Partly paid',
    paid: 'Paid',
    overpaid: 'Paid, with extra',
    expired: 'Expired',
    cancelled: 'Cancelled',
};

export const eventLabel: Record<string, string> = {
    'invoice.payment_detected': 'Payment seen on chain',
    'invoice.partially_paid': 'Part of the amount confirmed',
    'invoice.paid': 'Paid in full',
    'invoice.overpaid': 'Paid more than asked',
    'invoice.expired': 'Expired before payment',
    'invoice.late_payment': 'Payment arrived after expiry',
    'invoice.cancelled': 'Cancelled',
};

export function short(hex: string, keep = 6): string {
    return `${hex.slice(0, keep + 2)}…${hex.slice(-4)}`;
}

/** Groups the integer part: "12500.5" -> "12,500.50". */
export function money(amount: string): string {
    const [whole = '0', fraction = '00'] = amount.split('.');
    return `${whole.replace(/\B(?=(\d{3})+(?!\d))/g, ',')}.${fraction}`;
}

export function timeLeft(iso: string, now = Date.now()): string {
    const seconds = Math.max(0, Math.floor((Date.parse(iso) - now) / 1000));
    if (seconds === 0) return 'expired';
    const minutes = Math.floor(seconds / 60);
    if (minutes >= 60) return `${Math.floor(minutes / 60)} h ${minutes % 60} min`;
    return `${minutes}:${String(seconds % 60).padStart(2, '0')}`;
}

export function clock(iso: string): string {
    return new Date(iso).toLocaleString('en-GB', { day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit' });
}
