<?php
// _Public::bootstrap_style_efb(), bootstrap_style_efb_(): no caller since v3.6.11 (in core or the add-ons). Their 273 KB
// inline copy of bootstrap is gone; for any outside caller they enqueue the same shipped stylesheet (WordPress prints it).
namespace Emsfb;
defined('ABSPATH') || exit;
trait Public_Bootstrap_Styles {
	public function bootstrap_style_efb($w){
		wp_enqueue_style('Emsfb-bootstrap-css', EMSFB_PLUGIN_URL . 'includes/admin/assets/css/bootstrap.min-efb.css', array(), EMSFB_PLUGIN_VERSION);
		return '';
	}
	public function bootstrap_style_efb_($w){
		return $this->bootstrap_style_efb($w);
	}
}
