import { reactive } from 'vue';

import { api, apiKey } from './api';

/** The signed-in merchant. In the local demo the key is fetched automatically. */
export const session = reactive({
    ready: false,
    merchant: '',
    wallet: '',
    demo: false,
    error: null as string | null,
});

export async function signIn(key?: string): Promise<void> {
    if (key) apiKey.set(key);
    if (!apiKey.get()) {
        try {
            apiKey.set((await api.demoSession()).data.api_key);
            session.demo = true;
        } catch {
            session.ready = true;
            return; // not a demo: the user pastes a key
        }
    }
    try {
        const { data } = await api.webhook();
        session.merchant = data.merchant_name;
        session.wallet = data.wallet_address;
        session.error = null;
    } catch {
        apiKey.clear();
        session.error = 'That API key was not accepted.';
    }
    session.ready = true;
}
