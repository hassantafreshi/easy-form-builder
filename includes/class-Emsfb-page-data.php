<?php
namespace Emsfb;

defined('ABSPATH') || exit;

/** What a form's page tells its scripts (ajax_object_efm): without what no script of this page reads. */
class Page_Data {
	/**
	 * Phrases only one script reads => that script. Left out while it is not queued; a second form of the page, or a late
	 * one, prints the whole object again. tests/test-page-phrases.js compares this list with the scripts.
	 */
	const GROUPS = array(
		'efb-recorder-js'        => 'rec(?!Uploaded$)[A-Z]\w+',
		'efb-cal-ui'             => 'cal_(?!err_(?:before_min|after_max)$)\w+',
		'efb-verify-js'          => 'vrf\w+',
		'efb-field-rules-js'     => 'tv(?!Pw(Strength|Weak|Fair|Good|Strong|Mismatch_)$)[A-Z]\w+',
		'efb-layout-js'          => 'rvw\w+|sig(Draw|Type|TypeLbl)',
		'efb-rich-text-js'       => 'rte[A-Z]\w+',
		'efb-masks-js'           => 'msk(?!Format_$)\w+',
		'efb-choices-js'         => 'rnk\w+|otherReq|selectAll|m(in|ax)SelM_|soldOut|invLeftN',
		'efb-repeater-js'        => 'rpt\w+|row(Added|Removed)|(remove|expand|collapse)Row|removeRowConfirm',
		'efb-upload-js'          => 'file(Queued|Failed|TooBigMB|TypeRefused|TotalOver|WaitUploads|RemovedA11y|Resizing)|files(AddMore|CountOf)|dragAndDropMany|retryUpload|removeFileNamed|m(ax|in)Files\w+|maxTotalMsg',
		'efb-response-viewer-js' => 'hdnBadge|prv\w+|rt(Bold|Italic|Underline)|clearFormatting|reply\w+|trackNo|videoDownloadLink|downloadViedo|atcfle|enterYourMessage',
	);
	/** Phrases the server writes into the page or an answer itself; no script reads them. */
	const SERVER = 'youCantUseHTMLTagOrBlank|areYouSureYouWantDeleteItem|selectOpetionDisabled|errorV01|password8Chars|yourInformationRegistered|trackingForm|contactUs|noComment|copyTrackingcode|itAppearedStepsEmpty|youUseProElements|thisEmailNotificationReceive|activeTrackingCode|howToAddGoogleMap|availableProVersion|pleaseReporProblem|reportProblem|serverEmailAble|sMTPNotWork|fileIsNotRight|registerForm|somethingWentWrongTryAgain|errorVerifyingRecaptcha|selectedAllOption|waitingLoadingRecaptcha|contactusForm|sentBy|youRecivedNewMessage|formNExist|formPrivateM|errorSiteKeyM|incorrectUP|newPassM|surveyComplatedM|errorSettingNFound|errorMRobot|cCodeNFound|errorFilePer|nAllowedUseHtml|messageSent|WeRecivedUrM|thankFillForm|thankRegistering|thankSubscribing|thankDonePoll|MMessageNSendEr|limFullM|limReachedM|limReachedUntilM|schedPendingM|schedClosedM|roleDeniedM|upgAdminFieldNote|upgAdminFieldLink|thisFeatureAvailableFreePlusPro|addrSaShortOrFull|stUnavailable|rc3Notice';

	/** @param array $o ajax_object_efm. @return array The same without the unread parts. */
	public static function lean($o) {
		$out = self::SERVER;
		foreach (self::GROUPS as $handle => $keys) if (!wp_script_is($handle, 'enqueued')) $out .= '|' . $keys;
		if (isset($o['text']) && is_array($o['text'])) $o['text'] = array_diff_key($o['text'], array_flip(preg_grep('/^(?:' . $out . ')$/', array_keys($o['text']))));
		// The colours of an opened response (printed twice), and of the add-ons only the one a script asks for.
		$own = isset($o['form_setting']) && is_array($o['form_setting']) ? $o['form_setting'] : null;
		if ($own && isset($own['addons'])) {
			$own['addons'] = (array) $own['addons'];
			$own['addons'] = isset($own['addons']['AdnOF']) ? array('AdnOF' => $own['addons']['AdnOF']) : new \stdClass();
		}
		if ($own) $o['form_setting'] = array_diff_key($own, array_flip(preg_grep('/^resp[A-Z]/', array_keys($own))));
		if (!wp_script_is('efb-response-viewer-js', 'enqueued')) $o = array_diff_key($o, array_flip(preg_grep('/^resp[A-Z]/', array_keys($o))));
		return $o;
	}

	/**
	 * Two forms of a page with the same field ids (a form and its duplicate, two forms of one template): the later one is
	 * printed with ids of its own (first character + "zq<form>q" + rest). efb_own_ids_efb() (core-efb.js) takes the mark off
	 * all the page sends and puts it on the answers: the server, the entries and the stored form never see one.
	 * @return array id => id on this page; empty for nearly every form.
	 */
	public static function own_ids($fid, $rows) {
		static $seen = array(), $maps = array();
		$fid = (int) $fid;
		if (isset($maps[$fid])) return $maps[$fid];
		$maps[$fid] = array();
		foreach ((array) $rows as $r) {
			$id = is_array($r) && isset($r['id_']) && is_string($r['id_']) ? $r['id_'] : '';
			// Made-up ids only: names the scripts know (usernameRegisterEFB) and words stay.
			if (!preg_match('/^(?=.*[a-zA-Z])(?=.*(?:\d|[jqxz]|[^aeiouyAEIOUY]{5}))(?!.*(?:EFB|login|egister))[a-zA-Z0-9]{8,12}$/D', $id)) continue;
			if (!isset($seen[$id])) $seen[$id] = $fid;
			elseif ($seen[$id] !== $fid) $maps[$fid][$id] = $id[0] . 'zq' . $fid . 'q' . substr($id, 1);
		}
		return $maps[$fid];
	}
}
