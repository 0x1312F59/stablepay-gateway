<script setup lang="ts">
// The hosted payment page a merchant sends customers to.
import QRCode from 'qrcode';
import { createWalletClient, custom, defineChain, erc20Abi, type EIP1193Provider } from 'viem';
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';

import Rosette from '../components/Rosette.vue';
import { api, ApiError, type Checkout } from '../lib/api';
import { money, short, timeLeft } from '../lib/format';

const props = defineProps<{ id: string }>();

const checkout = ref<Checkout | null>(null);
const error = ref<string | null>(null);
const notice = ref<string | null>(null);
const busy = ref(false);
const qr = ref('');
const copied = ref(false);
const now = ref(Date.now());

let poll: ReturnType<typeof setInterval> | undefined;
let tick: ReturnType<typeof setInterval> | undefined;

async function load() {
    try {
        checkout.value = (await api.checkout(props.id)).data;
        error.value = null;
    } catch (e) {
        error.value = e instanceof ApiError && e.status === 404 ? 'This payment link does not exist.' : 'Cannot reach the payment service. Retrying…';
    }
}

onMounted(() => {
    load();
    poll = setInterval(load, 1500);
    tick = setInterval(() => (now.value = Date.now()), 1000);
});
onBeforeUnmount(() => {
    clearInterval(poll);
    clearInterval(tick);
});

const open = computed(() => checkout.value?.status === 'pending' || checkout.value?.status === 'partially_paid');
const settled = computed(() => checkout.value?.status === 'paid' || checkout.value?.status === 'overpaid');
const confirming = computed(() => checkout.value?.payments.find((p) => p.confirmations < (checkout.value?.confirmations_required ?? 0)));

/** EIP-681 payment request, understood by mobile wallets that scan the code. */
const paymentUri = computed(() => {
    const c = checkout.value;
    if (!c) return '';
    return `ethereum:${c.token_address}@${c.chain_id}/transfer?address=${c.deposit_address}&uint256=${c.amount_due_base_units}`;
});

watch(paymentUri, async (uri) => {
    if (uri) qr.value = await QRCode.toDataURL(uri, { margin: 0, width: 360, color: { dark: '#13302A', light: '#FBFCFA' } });
});

const headline = computed(() => {
    const c = checkout.value;
    if (!c) return '';
    switch (c.status) {
        case 'paid':
            return 'Payment received. You can close this page.';
        case 'overpaid':
            return `Payment received, ${money(c.amount_received)} ${c.currency} in total. The merchant will contact you about the difference.`;
        case 'expired':
            return 'This payment request has expired. Ask the merchant for a new one.';
        case 'cancelled':
            return 'The merchant cancelled this payment request.';
        default:
            if (confirming.value) {
                return `Payment seen. Waiting for confirmations: ${confirming.value.confirmations} of ${c.confirmations_required}.`;
            }
            return c.status === 'partially_paid'
                ? `${money(c.amount_received)} ${c.currency} received. Please send the remaining amount.`
                : `Send exactly this amount of ${c.currency} to the address below.`;
    }
});

async function copyAddress() {
    if (!checkout.value) return;
    await navigator.clipboard.writeText(checkout.value.deposit_address);
    copied.value = true;
    setTimeout(() => (copied.value = false), 1500);
}

async function run(action: () => Promise<string>) {
    busy.value = true;
    notice.value = null;
    try {
        notice.value = await action();
        await load();
    } catch (e) {
        notice.value = e instanceof Error ? e.message : String(e);
    } finally {
        busy.value = false;
    }
}

function payWithWallet() {
    return run(async () => {
        const c = checkout.value!;
        const provider = (window as { ethereum?: EIP1193Provider }).ethereum;
        if (!provider) throw new Error('No browser wallet found. Scan the code with a mobile wallet instead.');
        const chain = defineChain({
            id: c.chain_id,
            name: `Chain ${c.chain_id}`,
            nativeCurrency: { name: 'Ether', symbol: 'ETH', decimals: 18 },
            rpcUrls: { default: { http: [c.rpc_url] } },
        });
        const wallet = createWalletClient({ chain, transport: custom(provider) });
        const [account] = await wallet.requestAddresses();
        if (!account) throw new Error('The wallet did not share an account.');
        try {
            await wallet.switchChain({ id: chain.id });
        } catch {
            await wallet.addChain({ chain });
        }
        await wallet.writeContract({
            account,
            address: c.token_address,
            abi: erc20Abi,
            functionName: 'transfer',
            args: [c.deposit_address, BigInt(c.amount_due_base_units)],
        });
        return 'Payment sent from your wallet.';
    });
}

function simulate(part: 'full' | 'half') {
    return run(async () => {
        const c = checkout.value!;
        const amount = part === 'half' ? (Number(c.amount_due) / 2).toFixed(c.decimals) : undefined;
        await api.demoPay(c.id, amount);
        return part === 'half' ? `A demo customer sent ${amount} ${c.currency}.` : 'A demo customer sent the full amount.';
    });
}
</script>

<template>
    <main class="checkout">
        <p v-if="error && !checkout" class="checkout-error">{{ error }}</p>

        <article v-if="checkout" class="slip" :class="{ 'slip-settled': settled }" aria-live="polite">
            <header class="slip-head">
                <p class="slip-payee">Pay {{ checkout.merchant }}</p>
                <p v-if="checkout.description" class="slip-for">{{ checkout.description }}</p>
            </header>

            <div class="slip-amount">
                <Rosette class="slip-rosette" :sealed="settled" />
                <p class="amount">
                    <span class="amount-figure">{{ money(open ? checkout.amount_due : checkout.amount) }}</span>
                    <span class="amount-currency">{{ checkout.currency }}</span>
                </p>
            </div>

            <p class="slip-headline">{{ headline }}</p>

            <template v-if="open">
                <div class="slip-pay">
                    <img v-if="qr" class="slip-qr" :src="qr" alt="Payment code for mobile wallets" width="180" height="180" />
                    <div class="slip-address">
                        <p class="field-label">To this address, on chain {{ checkout.chain_id }}</p>
                        <p class="address">{{ checkout.deposit_address }}</p>
                        <button type="button" class="button button-quiet" @click="copyAddress">
                            {{ copied ? 'Copied' : 'Copy address' }}
                        </button>
                    </div>
                </div>

                <div class="slip-actions">
                    <button type="button" class="button button-primary" :disabled="busy" @click="payWithWallet">Pay with browser wallet</button>
                    <template v-if="checkout.demo">
                        <button type="button" class="button button-quiet" :disabled="busy" @click="simulate('full')">Simulate customer payment</button>
                        <button type="button" class="button button-quiet" :disabled="busy" @click="simulate('half')">Simulate paying half</button>
                    </template>
                </div>
                <p v-if="notice" class="slip-notice">{{ notice }}</p>
            </template>

            <dl class="slip-terms">
                <div>
                    <dt>Invoice</dt>
                    <dd class="serial">{{ checkout.id }}</dd>
                </div>
                <div v-if="checkout.reference">
                    <dt>Merchant reference</dt>
                    <dd>{{ checkout.reference }}</dd>
                </div>
                <div v-if="open">
                    <dt>Time left</dt>
                    <dd>{{ timeLeft(checkout.expires_at, now) }}</dd>
                </div>
                <div v-if="checkout.payments.length">
                    <dt>Transactions</dt>
                    <dd>
                        <span v-for="p in checkout.payments" :key="p.tx_hash" class="tx">
                            {{ money(p.amount) }} {{ checkout.currency }} in {{ short(p.tx_hash) }}
                        </span>
                    </dd>
                </div>
            </dl>
        </article>

        <p class="checkout-foot">Payments go straight to the merchant's wallet. StablePay never holds them.</p>
    </main>
</template>
