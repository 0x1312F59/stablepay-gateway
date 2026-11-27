// SPDX-License-Identifier: MIT
pragma solidity 0.8.39;

import {Script, console} from "forge-std/Script.sol";

import {DemoDollar} from "../src/DemoDollar.sol";
import {ForwarderFactory} from "../src/ForwarderFactory.sol";

/// @notice Deploys the factory and a demo stablecoin to a local Anvil chain, gives the demo
/// customer accounts some coins, and writes the addresses to deployments/local.json.
///
///     forge script script/DeployLocal.s.sol --rpc-url http://localhost:8545 --broadcast \
///         --mnemonics "test test test test test test test test test test test junk" --mnemonic-indexes 0
contract DeployLocal is Script {
    string internal constant MNEMONIC = "test test test test test test test test test test test junk";

    function run() external {
        vm.startBroadcast();
        ForwarderFactory factory = new ForwarderFactory();
        DemoDollar dusd = new DemoDollar();
        // Anvil accounts 2-5 play customers in the demo.
        for (uint32 i = 2; i <= 5; ++i) {
            dusd.mint(vm.addr(vm.deriveKey(MNEMONIC, i)), 10_000e6);
        }
        vm.stopBroadcast();

        string memory json = "deployment";
        vm.serializeUint(json, "chainId", block.chainid);
        vm.serializeUint(json, "deployBlock", block.number);
        vm.serializeAddress(json, "token", address(dusd));
        string memory out = vm.serializeAddress(json, "factory", address(factory));
        vm.writeJson(out, "../deployments/local.json");
        console.log("ForwarderFactory", address(factory));
        console.log("DemoDollar      ", address(dusd));
    }
}
