<?php
/**
 * Not shipped. A second test gateway (tests/payments-mock's provider under another slug), loaded by the e2e mu-plugin
 * efb-e2e-pay-a.php for the P2-PAY-A scenario: a form with two gateways.
 */
namespace Emsfb\Payments;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Mock2_Gateway extends Mock_Gateway {
	public function slug() { return 'efbmock2'; }
	public function label() { return 'Second test gateway'; }
	public function methods( Settings $s ) {
		return array( array( 'card', 'Card' ) );
	}
}
