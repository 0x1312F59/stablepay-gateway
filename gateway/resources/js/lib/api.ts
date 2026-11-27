// Typed access to the gateway API.

export type InvoiceStatus = 'pending' | 'partially_paid' | 'paid' | 'overpaid' | 'expired' | 'cancelled';

export interface Invoice {
    id: string;
    reference: string | null;
    description: string | null;
    status: InvoiceStatus;
    currency: string;
    amount: string;
    amount_confirmed: string;
    amount_pending: string;
    amount_due: string;
    deposit_address: string;
    payment_url: string;
    expires_at: string;
    paid_at: string | null;
    sweep_tx_hash: string | null;
    swept_at: string | null;
    created_at: string;
}

export interface InvoiceDetail extends Invoice {
    payments: { tx_hash: string; from: string; amount: string; block_number: number; after_expiry: boolean }[];
    events: {
        id: string;
        type: string;
        created_at: string;
        delivered_at: string | null;
        attempts: { attempt: number; status_code: number | null; error: string | null; duration_ms: number; at: string }[];
    }[];
}

export interface Checkout {
    id: string;
    merchant: string;
    description: string | null;
    reference: string | null;
    status: InvoiceStatus;
    currency: string;
    amount: string;
    amount_received: string;
    amount_due: string;
    amount_due_base_units: string;
    decimals: number;
    chain_id: number;
    rpc_url: string;
    token_address: `0x${string}`;
    deposit_address: `0x${string}`;
    expires_at: string;
    confirmations_required: number;
    payments: { tx_hash: string; amount: string; confirmations: number }[];
    demo: boolean;
}

export interface StoreReceipt {
    event_id: string;
    type: string;
    signature_valid: boolean;
    invoice_id: string | null;
    status: string | null;
    received_at: string;
}

export class ApiError extends Error {
    constructor(message: string, public status: number, public errors: Record<string, string[]> = {}) {
        super(message);
    }
}

const KEY_STORAGE = 'stablepay.apiKey';

export const apiKey = {
    get: () => localStorage.getItem(KEY_STORAGE),
    set: (key: string) => localStorage.setItem(KEY_STORAGE, key),
    clear: () => localStorage.removeItem(KEY_STORAGE),
};

async function request<T>(method: string, path: string, body?: unknown, auth = true): Promise<T> {
    const headers: Record<string, string> = { Accept: 'application/json', 'Content-Type': 'application/json' };
    const key = apiKey.get();
    if (auth && key) headers.Authorization = `Bearer ${key}`;
    const response = await fetch(`/api${path}`, { method, headers, body: body === undefined ? undefined : JSON.stringify(body) });
    const json = await response.json().catch(() => ({}));
    if (!response.ok) throw new ApiError(json.message ?? `Request failed (${response.status})`, response.status, json.errors);
    return json as T;
}

export const api = {
    invoices: (status?: string) => request<{ data: Invoice[] }>('GET', `/v1/invoices${status ? `?status=${status}` : ''}`),
    invoice: (id: string) => request<{ data: InvoiceDetail }>('GET', `/v1/invoices/${id}`),
    createInvoice: (body: { amount: string; reference?: string; description?: string }) =>
        request<{ data: Invoice }>('POST', '/v1/invoices', body),
    cancelInvoice: (id: string) => request<{ data: Invoice }>('POST', `/v1/invoices/${id}/cancel`),
    webhook: () => request<{ data: { url: string | null; wallet_address: string; merchant_name: string } }>('GET', '/v1/webhook'),
    updateWebhook: (url: string | null) => request('PUT', '/v1/webhook', { url }),
    rotateSecret: () => request<{ data: { secret: string } }>('POST', '/v1/webhook/secret'),
    retryEvent: (id: string) => request('POST', `/v1/webhook/events/${id}/retry`),

    checkout: (id: string) => request<{ data: Checkout }>('GET', `/checkout/${id}`, undefined, false),

    demoSession: () => request<{ data: { api_key: string } }>('GET', '/demo/session', undefined, false),
    demoPay: (id: string, amount?: string) => request<{ data: { tx_hash: string } }>('POST', `/demo/invoices/${id}/pay`, amount ? { amount } : {}, false),
    demoReorg: (depth: number) => request('POST', '/demo/reorg', { depth }, false),
    demoStore: () => request<{ data: StoreReceipt[] }>('GET', '/demo/store', undefined, false),
};
