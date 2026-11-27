<?php

// Contract addresses come from the deploy step's output unless set explicitly.
$deploymentFile = env('DEPLOYMENT_FILE', base_path('../deployments/local.json'));
$deployment = is_file($deploymentFile) ? json_decode((string) file_get_contents($deploymentFile), true) : [];

return [
    'rpc_url' => env('RPC_URL', 'http://127.0.0.1:8545'),
    // The chain's RPC as reachable from a customer's browser wallet.
    'public_rpc_url' => env('PUBLIC_RPC_URL', 'http://localhost:8545'),
    'chain_id' => (int) env('CHAIN_ID', $deployment['chainId'] ?? 31337),
    'factory_address' => strtolower((string) env('FACTORY_ADDRESS', $deployment['factory'] ?? '')),
    'start_block' => (int) env('START_BLOCK', $deployment['deployBlock'] ?? 0),

    'token' => [
        'address' => strtolower((string) env('TOKEN_ADDRESS', $deployment['token'] ?? '')),
        'symbol' => env('TOKEN_SYMBOL', 'DUSD'),
        'decimals' => (int) env('TOKEN_DECIMALS', 6),
    ],

    // A payment counts once it is this many blocks deep. Webhooks for "paid" are only sent
    // after that, so reorganisations shallower than this can never produce a wrong one.
    'confirmations' => (int) env('CONFIRMATIONS', 3),
    'invoice_ttl_minutes' => (int) env('INVOICE_TTL_MINUTES', 60),
    // Expired and settled invoices keep being watched this long, to record late payments.
    'late_payment_window_hours' => (int) env('LATE_PAYMENT_WINDOW_HOURS', 24),
    'blocks_per_scan' => (int) env('BLOCKS_PER_SCAN', 500),
    'reorg_depth' => (int) env('REORG_DEPTH', 64),

    // Pays gas for sweeps. It never holds customer funds: sweeps can only pay the merchant.
    'operator_private_key' => env('OPERATOR_PRIVATE_KEY'),
    'auto_sweep' => (bool) env('AUTO_SWEEP', true),

    // Local demo helpers: demo credentials, simulated customer payments, the demo store.
    'demo' => (bool) env('DEMO_MODE', false),
    'demo_customer_private_key' => env('DEMO_CUSTOMER_PRIVATE_KEY'),
];
