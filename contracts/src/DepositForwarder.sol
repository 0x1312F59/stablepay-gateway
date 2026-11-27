// SPDX-License-Identifier: MIT
pragma solidity 0.8.39;

import {Clones} from "@openzeppelin/contracts/proxy/Clones.sol";
import {IERC20} from "@openzeppelin/contracts/token/ERC20/IERC20.sol";
import {SafeERC20} from "@openzeppelin/contracts/token/ERC20/utils/SafeERC20.sol";

/// @title DepositForwarder
/// @notice Implementation behind every invoice's deposit address. Each clone carries its
/// merchant as an immutable argument and can only ever send tokens to that merchant.
contract DepositForwarder {
    using SafeERC20 for IERC20;

    address private immutable _implementation = address(this);

    event Flushed(IERC20 indexed token, address indexed merchant, uint256 amount);

    error NotAClone();

    /// @notice Sends the whole balance of `token` to the merchant. Anyone may call it.
    function flush(IERC20 token) external returns (uint256 amount) {
        if (address(this) == _implementation) revert NotAClone();
        address merchant_ = merchant();
        amount = token.balanceOf(address(this));
        if (amount != 0) token.safeTransfer(merchant_, amount);
        emit Flushed(token, merchant_, amount);
    }

    /// @notice The merchant this clone forwards to.
    function merchant() public view returns (address) {
        // The factory always passes exactly the 20 bytes of the merchant address.
        // forge-lint: disable-next-line(unsafe-typecast)
        return address(bytes20(Clones.fetchCloneArgs(address(this))));
    }
}
