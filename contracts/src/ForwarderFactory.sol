// SPDX-License-Identifier: MIT
pragma solidity 0.8.39;

import {Clones} from "@openzeppelin/contracts/proxy/Clones.sol";
import {IERC20} from "@openzeppelin/contracts/token/ERC20/IERC20.sol";

import {DepositForwarder} from "./DepositForwarder.sol";

/// @title ForwarderFactory
/// @notice Gives every invoice its own deposit address without deploying anything up front.
///
/// The address of an invoice is known as soon as the invoice exists: it is the CREATE2
/// address of a minimal clone whose only argument is the merchant. Customers pay to it
/// like to any wallet. Sweeping deploys the clone if needed and forwards the balance to the
/// merchant. Because the merchant is part of the address, nobody, including the operator
/// of the gateway, can redirect the funds anywhere else.
contract ForwarderFactory {
    DepositForwarder public immutable implementation;

    event Swept(
        bytes32 indexed invoiceId,
        address indexed merchant,
        address indexed depositAddress,
        IERC20 token,
        uint256 amount
    );

    constructor() {
        implementation = new DepositForwarder();
    }

    /// @notice The deposit address of `invoiceId` for `merchant`.
    function depositAddress(address merchant, bytes32 invoiceId) public view returns (address) {
        return Clones.predictDeterministicAddressWithImmutableArgs(
            address(implementation), abi.encodePacked(merchant), invoiceId
        );
    }

    /// @notice Forwards everything paid to an invoice's deposit address to its merchant.
    /// Anyone may call it; the funds can only go to `merchant`.
    function sweep(address merchant, bytes32 invoiceId, IERC20 token) external returns (uint256 amount) {
        address deposit = depositAddress(merchant, invoiceId);
        if (deposit.code.length == 0) {
            Clones.cloneDeterministicWithImmutableArgs(
                address(implementation), abi.encodePacked(merchant), invoiceId
            );
        }
        amount = DepositForwarder(deposit).flush(token);
        // Informational only: the gateway accounts for payments from the token's own Transfer
        // logs, so a token that reenters here cannot affect what is recorded as paid.
        // forge-lint: disable-next-line(reentrancy-events)
        emit Swept(invoiceId, merchant, deposit, token, amount);
    }
}
