#!/bin/sh
# Deploys the contracts unless the recorded deployment still exists on the chain.
set -eu
RPC="${RPC_URL:-http://anvil:8545}"
OUT=/app/deployments/local.json
MNEMONIC="test test test test test test test test test test test junk"  # Anvil's public dev mnemonic

if [ -f "$OUT" ]; then
  factory=$(sed -n 's/.*"factory": *"\(0x[0-9a-fA-F]*\)".*/\1/p' "$OUT")
  if [ -n "$factory" ] && [ "$(cast code "$factory" --rpc-url "$RPC")" != "0x" ]; then
    echo "contracts already deployed at $factory"
    exit 0
  fi
fi

cd /app/contracts
forge script script/DeployLocal.s.sol --rpc-url "$RPC" --broadcast --mnemonics "$MNEMONIC" --mnemonic-indexes 0
