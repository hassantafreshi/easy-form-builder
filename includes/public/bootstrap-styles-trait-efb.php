<?php
// _Public::bootstrap_style_efb(), bootstrap_style_efb_(): no caller since v3.6.11 (in core or the add-ons). Their 273 KB
// inline copy of bootstrap is gone; for any outside caller they return a link to the same shipped stylesheet.
namespace Emsfb;
defined('ABSPATH') || exit;
trait Public_Bootstrap_Styles {
	public function bootstrap_style_efb($w){
		return "<link rel='stylesheet' href='" . EMSFB_PLUGIN_URL . "includes/admin/assets/css/bootstrap.min-efb.css' />";
	}
	public function bootstrap_style_efb_($w){
		return $this->bootstrap_style_efb($w);
	}
}
