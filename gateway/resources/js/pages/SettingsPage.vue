<script setup lang="ts">
import { onMounted, ref } from 'vue';

import { api, ApiError, apiKey } from '../lib/api';
import { session } from '../lib/session';

const url = ref('');
const saved = ref<string | null>(null);
const error = ref<string | null>(null);
const secret = ref<string | null>(null);
const origin = window.location.origin;
const key = apiKey.get() ?? '';

onMounted(async () => {
    url.value = (await api.webhook()).data.url ?? '';
});

async function save() {
    error.value = null;
    saved.value = null;
    try {
        await api.updateWebhook(url.value.trim() || null);
        saved.value = url.value.trim() ? 'Webhook address saved.' : 'Webhooks turned off.';
    } catch (e) {
        error.value = e instanceof ApiError ? (e.errors.url?.[0] ?? e.message) : String(e);
    }
}

async function rotate() {
    secret.value = (await api.rotateSecret()).data.secret;
}

const createExample = `curl -X POST ${origin}/api/v1/invoices \\
  -H "Authorization: Bearer ${key.slice(0, 10)}…" \\
  -H "Content-Type: application/json" \\
  -d '{"amount": "25.00", "reference": "order-1042", "description": "House espresso blend, 1 kg"}'`;

const verifyExample = `// PHP: verify a delivery before trusting it
$header = $_SERVER['HTTP_STABLEPAY_SIGNATURE'];       // "t=1764288000,v1=…"
parse_str(str_replace(',', '&', $header), $sig);
$expected = hash_hmac('sha256', $sig['t'] . '.' . file_get_contents('php://input'), $secret);
$valid = hash_equals($expected, $sig['v1']) && abs(time() - (int) $sig['t']) <= 300;`;
</script>

<template>
    <div class="settings">
        <section class="settings-block">
            <h2>Receiving payments</h2>
            <p>Payments are forwarded to <span class="address">{{ session.wallet }}</span>. Each invoice gets its own deposit address that can only pay out to this wallet.</p>
        </section>

        <section class="settings-block">
            <h2>Webhooks</h2>
            <p>StablePay sends a signed POST request to this address when a payment is seen, confirmed, or an invoice expires. Failed deliveries are retried for about a day.</p>
            <form class="settings-form" @submit.prevent="save">
                <label class="field field-wide">
                    <span class="field-label">Endpoint</span>
                    <input v-model="url" type="url" placeholder="https://shop.example/stablepay/webhooks" />
                </label>
                <button class="button button-primary" type="submit">Save endpoint</button>
            </form>
            <p v-if="saved" class="settings-ok">{{ saved }}</p>
            <p v-if="error" class="field-error">{{ error }}</p>

            <div class="secret">
                <p>Every delivery carries a <code>StablePay-Signature</code> header made with your signing secret.</p>
                <button class="button button-quiet" type="button" @click="rotate">Create a new signing secret</button>
                <p v-if="secret" class="secret-value">
                    <code>{{ secret }}</code>
                    <span>Copy it now: it is shown only once, and the previous secret stops working.</span>
                </p>
            </div>
        </section>

        <section class="settings-block">
            <h2>Integrating</h2>
            <p>Create invoices from your shop with your API key, then send the customer to the invoice's <code>payment_url</code>.</p>
            <pre><code>{{ createExample }}</code></pre>
            <pre><code>{{ verifyExample }}</code></pre>
        </section>
    </div>
</template>
