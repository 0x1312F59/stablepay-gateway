// SPDX-License-Identifier: MIT
pragma solidity 0.8.39;

import {Test} from "forge-std/Test.sol";

import {DemoDollar} from "../src/DemoDollar.sol";
import {DepositForwarder} from "../src/DepositForwarder.sol";
import {ForwarderFactory} from "../src/ForwarderFactory.sol";

contract ForwarderFactoryTest is Test {
    ForwarderFactory internal factory;
    DemoDollar internal dusd;
    address internal merchant = makeAddr("merchant");
    address internal customer = makeAddr("customer");
    bytes32 internal constant INVOICE = keccak256("invoice-1");

    function setUp() public {
        factory = new ForwarderFactory();
        dusd = new DemoDollar();
        dusd.mint(customer, 1_000e6);
    }

    function _pay(address to, uint256 amount) internal {
        vm.prank(customer);
        dusd.transfer(to, amount);
    }

    function test_DepositAddressIsKnownBeforeDeployment() public view {
        address deposit = factory.depositAddress(merchant, INVOICE);
        assertEq(deposit.code.length, 0);
        assertEq(deposit, factory.depositAddress(merchant, INVOICE)); // deterministic
    }

    function test_AddressesDifferPerInvoiceAndMerchant() public {
        address a = factory.depositAddress(merchant, INVOICE);
        assertTrue(a != factory.depositAddress(merchant, keccak256("invoice-2")));
        assertTrue(a != factory.depositAddress(makeAddr("other merchant"), INVOICE));
    }

    function test_SweepForwardsEarlierPaymentsToMerchant() public {
        address deposit = factory.depositAddress(merchant, INVOICE);
        _pay(deposit, 25e6);
        _pay(deposit, 5.5e6); // a second, partial payment

        uint256 swept = factory.sweep(merchant, INVOICE, dusd);

        assertEq(swept, 30.5e6);
        assertEq(dusd.balanceOf(merchant), 30.5e6);
        assertEq(dusd.balanceOf(deposit), 0);
        assertGt(deposit.code.length, 0, "clone deployed at the predicted address");
        assertEq(DepositForwarder(deposit).merchant(), merchant);
    }

    function test_AnyoneCanSweepButOnlyToMerchant() public {
        address deposit = factory.depositAddress(merchant, INVOICE);
        _pay(deposit, 10e6);
        address stranger = makeAddr("stranger");
        vm.prank(stranger);
        factory.sweep(merchant, INVOICE, dusd);
        assertEq(dusd.balanceOf(merchant), 10e6);
        assertEq(dusd.balanceOf(stranger), 0);

        // Calling the clone directly also pays the merchant.
        _pay(deposit, 3e6);
        vm.prank(stranger);
        DepositForwarder(deposit).flush(dusd);
        assertEq(dusd.balanceOf(merchant), 13e6);
    }

    function test_SweepingAgainAfterLatePayment() public {
        address deposit = factory.depositAddress(merchant, INVOICE);
        _pay(deposit, 10e6);
        factory.sweep(merchant, INVOICE, dusd);
        _pay(deposit, 2e6); // paid after the first sweep
        assertEq(factory.sweep(merchant, INVOICE, dusd), 2e6);
        assertEq(dusd.balanceOf(merchant), 12e6);
    }

    function test_SweepingAnEmptyAddressIsHarmless() public {
        assertEq(factory.sweep(merchant, INVOICE, dusd), 0);
        assertEq(factory.sweep(merchant, INVOICE, dusd), 0);
    }

    function test_ImplementationCannotBeFlushed() public {
        DepositForwarder implementation = factory.implementation();
        vm.expectRevert(DepositForwarder.NotAClone.selector);
        implementation.flush(dusd);
    }

    function test_SweepEmitsEvent() public {
        address deposit = factory.depositAddress(merchant, INVOICE);
        _pay(deposit, 7e6);
        vm.expectEmit(address(factory));
        emit ForwarderFactory.Swept(INVOICE, merchant, deposit, dusd, 7e6);
        factory.sweep(merchant, INVOICE, dusd);
    }

    function test_Gas_Sweep() public {
        address deposit = factory.depositAddress(merchant, INVOICE);
        _pay(deposit, 10e6);
        factory.sweep(merchant, INVOICE, dusd);
        vm.snapshotGasLastCall("sweep: first (deploys the clone)");
        _pay(deposit, 10e6);
        factory.sweep(merchant, INVOICE, dusd);
        vm.snapshotGasLastCall("sweep: later");
    }

    function testFuzz_SweepAlwaysPaysTheMerchantExactly(address merchant_, bytes32 invoiceId, uint96 amount)
        public
    {
        vm.assume(merchant_ != address(0) && merchant_.code.length == 0 && merchant_ != customer);
        amount = uint96(bound(amount, 1, 1_000e6));
        address deposit = factory.depositAddress(merchant_, invoiceId);
        vm.assume(deposit != merchant_);
        _pay(deposit, amount);
        uint256 before = dusd.balanceOf(merchant_);
        assertEq(factory.sweep(merchant_, invoiceId, dusd), amount);
        assertEq(dusd.balanceOf(merchant_) - before, amount);
        assertEq(dusd.balanceOf(deposit), 0);
    }
}
