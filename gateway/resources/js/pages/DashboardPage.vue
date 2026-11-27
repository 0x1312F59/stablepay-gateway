<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';

import StatusMark from '../components/StatusMark.vue';
import { api, ApiError, type Invoice, type InvoiceDetail, type StoreReceipt } from '../lib/api';
import { clock, eventLabel, money, short } from '../lib/format';
import { session } from '../lib/session';

const route = useRoute();
const router = useRouter();

const filters = [
    { value: '', label: 'All' },
    { value: 'pending,partially_paid', label: 'Awaiting' },
    { value: 'paid,overpaid', label: 'Paid' },
    { value: 'expired,cancelled', label: 'Closed' },
] as const;
const filter = ref('');
const invoices = ref<Invoice[]>([]);
const detail = ref<InvoiceDetail | null>(null);
const receipts = ref<StoreReceipt[]>([]);

const form = ref({ amount: '', reference: '', description: '' });
const formErrors = ref<Record<string, string[]>>({});
const creating = ref(false);

const selectedId = computed(() => (route.params.id as string | undefined) ?? null);

async function refresh() {
    invoices.value = (await api.invoices(filter.value || undefined)).data;
    if (selectedId.value) detail.value = (await api.invoice(selectedId.value)).data;
    if (session.demo) receipts.value = (await api.demoStore()).data;
}

let timer: ReturnType<typeof setInterval> | undefined;
onMounted(() => {
    refresh();
    timer = setInterval(refresh, 2000);
});
onBeforeUnmount(() => clearInterval(timer));
watch([filter, selectedId], () => {
    if (!selectedId.value) detail.value = null;
    refresh();
});

async function create() {
    creating.value = true;
    formErrors.value = {};
    try {
        const { data } = await api.createInvoice({
            amount: form.value.amount.trim(),
            reference: form.value.reference.trim() || undefined,
            description: form.value.description.trim() || undefined,
        });
        form.value = { amount: '', reference: '', description: '' };
        await router.push(`/invoices/${data.id}`);
    } catch (e) {
        formErrors.value = e instanceof ApiError ? e.errors : { amount: [String(e)] };
    } finally {
        creating.value = false;
    }
}

async function cancel(id: string) {
    await api.cancelInvoice(id);
    await refresh();
}

/** Each stage of an invoice, from creation to the funds reaching the merchant. */
const timeline = computed(() => {
    const d = detail.value;
    if (!d) return [];
    const steps: { label: string; at: string | null; note?: string }[] = [{ label: 'Invoice created', at: d.created_at }];
    for (const event of d.events) {
        if (event.type === 'invoice.cancelled' || eventLabel[event.type]) {
            steps.push({ label: eventLabel[event.type] ?? event.type, at: event.created_at });
        }
    }
    if (d.swept_at && d.sweep_tx_hash) {
        steps.push({ label: 'Forwarded to your wallet', at: d.swept_at, note: short(d.sweep_tx_hash) });
    }
    return steps;
});
</script>

<template>
    <div class="dashboard">
        <section class="ledger" aria-labelledby="ledger-title">
            <form class="new-invoice" @submit.prevent="create">
                <h2 id="ledger-title">New invoice</h2>
                <div class="new-invoice-fields">
                    <label class="field field-amount">
                        <span class="field-label">Amount (DUSD)</span>
                        <input v-model="form.amount" inputmode="decimal" placeholder="25.00" required />
                    </label>
                    <label class="field">
                        <span class="field-label">Your reference</span>
                        <input v-model="form.reference" placeholder="Order 1042" />
                    </label>
                    <label class="field field-wide">
                        <span class="field-label">What it is for</span>
                        <input v-model="form.description" placeholder="House espresso blend, 1 kg" />
                    </label>
                    <button class="button button-primary" type="submit" :disabled="creating">Create invoice</button>
                </div>
                <p v-for="(messages, field) in formErrors" :key="field" class="field-error">{{ messages[0] }}</p>
            </form>

            <div class="ledger-head">
                <h2>Invoices</h2>
                <div class="filters" role="group" aria-label="Filter invoices">
                    <button
                        v-for="f in filters"
                        :key="f.value"
                        type="button"
                        :class="{ active: filter === f.value }"
                        :aria-pressed="filter === f.value"
                        @click="filter = f.value"
                    >
                        {{ f.label }}
                    </button>
                </div>
            </div>

            <p v-if="!invoices.length" class="empty">No invoices here yet. Create one above, then open its payment page.</p>
            <table v-else class="ledger-rows">
                <thead>
                    <tr>
                        <th scope="col">Invoice</th>
                        <th scope="col">Status</th>
                        <th scope="col" class="num">Amount</th>
                        <th scope="col" class="num">Received</th>
                    </tr>
                </thead>
                <tbody>
                    <tr
                        v-for="invoice in invoices"
                        :key="invoice.id"
                        :class="{ selected: invoice.id === selectedId }"
                        @click="router.push(`/invoices/${invoice.id}`)"
                    >
                        <th scope="row">
                            <RouterLink :to="`/invoices/${invoice.id}`">{{ invoice.reference ?? short(invoice.id, 8) }}</RouterLink>
                            <span class="ledger-sub">{{ invoice.description ?? clock(invoice.created_at) }}</span>
                        </th>
                        <td><StatusMark :status="invoice.status" /></td>
                        <td class="num">{{ money(invoice.amount) }}</td>
                        <td class="num">{{ money(invoice.amount_confirmed) }}</td>
                    </tr>
                </tbody>
            </table>
        </section>

        <aside class="inspector">
            <template v-if="detail">
                <header class="inspector-head">
                    <p class="serial">{{ detail.id }}</p>
                    <h2>{{ detail.reference ?? 'Invoice' }}</h2>
                    <StatusMark :status="detail.status" />
                </header>

                <dl class="figures">
                    <div><dt>Amount</dt><dd>{{ money(detail.amount) }} {{ detail.currency }}</dd></div>
                    <div><dt>Confirmed</dt><dd>{{ money(detail.amount_confirmed) }}</dd></div>
                    <div v-if="detail.amount_pending !== '0.00'"><dt>Confirming</dt><dd>{{ money(detail.amount_pending) }}</dd></div>
                    <div><dt>Deposit address</dt><dd class="address">{{ detail.deposit_address }}</dd></div>
                </dl>

                <div class="inspector-actions">
                    <a class="button button-primary" :href="`/pay/${detail.id}`" target="_blank" rel="noopener">Open payment page</a>
                    <button
                        v-if="detail.status === 'pending' || detail.status === 'partially_paid'"
                        type="button"
                        class="button button-quiet"
                        @click="cancel(detail.id)"
                    >
                        Cancel invoice
                    </button>
                </div>

                <h3>History</h3>
                <ol class="timeline">
                    <li v-for="(step, i) in timeline" :key="i">
                        <span class="timeline-label">{{ step.label }}</span>
                        <span class="timeline-at">{{ step.at ? clock(step.at) : '' }}<template v-if="step.note">, {{ step.note }}</template></span>
                    </li>
                </ol>

                <h3>Webhooks sent</h3>
                <p v-if="!detail.events.length" class="empty">None yet. Events are sent when a payment is seen, confirmed or expires.</p>
                <ul v-else class="deliveries">
                    <li v-for="event in detail.events" :key="event.id">
                        <span class="delivery-type">{{ event.type }}</span>
                        <span v-if="event.delivered_at" class="delivery-ok">delivered</span>
                        <span v-else-if="event.attempts.length" class="delivery-retry">
                            {{ event.attempts.length }} failed {{ event.attempts.length === 1 ? 'attempt' : 'attempts' }}, retrying
                        </span>
                        <span v-else class="delivery-wait">queued</span>
                    </li>
                </ul>
            </template>
            <p v-else class="empty inspector-empty">Select an invoice to see its payments, history and webhooks.</p>

            <section v-if="session.demo" class="store" aria-labelledby="store-title">
                <h3 id="store-title">The demo store's webhook inbox</h3>
                <p class="store-note">A stand-in for your shop's server. It checks every signature before trusting a delivery.</p>
                <p v-if="!receipts.length" class="empty">Nothing received yet.</p>
                <ul v-else class="deliveries">
                    <li v-for="r in receipts.slice(0, 8)" :key="r.event_id">
                        <span class="delivery-type">{{ r.type }}</span>
                        <span :class="r.signature_valid ? 'delivery-ok' : 'delivery-bad'">
                            {{ r.signature_valid ? 'signature valid' : 'signature rejected' }}
                        </span>
                    </li>
                </ul>
            </section>
        </aside>
    </div>
</template>
