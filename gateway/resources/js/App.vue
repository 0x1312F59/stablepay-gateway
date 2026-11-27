<script setup lang="ts">
import { computed, ref } from 'vue';
import { useRoute } from 'vue-router';

import { session, signIn } from './lib/session';

const route = useRoute();
const isCheckout = computed(() => route.name === 'checkout');
const key = ref('');
</script>

<template>
    <RouterView v-if="isCheckout" />
    <div v-else class="frame">
        <header class="topbar">
            <RouterLink to="/" class="wordmark">StablePay</RouterLink>
            <nav v-if="session.merchant" class="topnav" aria-label="Sections">
                <RouterLink to="/" :class="{ active: route.name !== 'settings' }">Invoices</RouterLink>
                <RouterLink to="/settings" active-class="active">Settings</RouterLink>
            </nav>
            <p v-if="session.merchant" class="topbar-merchant">{{ session.merchant }}</p>
        </header>

        <main v-if="session.merchant">
            <RouterView />
        </main>
        <form v-else-if="session.ready" class="sign-in" @submit.prevent="signIn(key)">
            <h1>Sign in with your API key</h1>
            <label class="field field-wide">
                <span class="field-label">API key</span>
                <input v-model="key" placeholder="sk_…" autocomplete="off" required />
            </label>
            <p v-if="session.error" class="field-error">{{ session.error }}</p>
            <button class="button button-primary" type="submit">Sign in</button>
        </form>
    </div>
</template>
