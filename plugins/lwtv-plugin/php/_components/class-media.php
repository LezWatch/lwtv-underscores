<?php
/**
 * Library: Media
 * Description: Checks on uploaded media. For now, the AI image check and
 * its after-upload pop-up.
 */

namespace LWTV\_Components;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use LWTV\Media\Ai_Check;
use LWTV\Media\Ai_Prompt_Rest;

class Media implements Component {

	/*
	 * Init
	 */
	public function init(): void {
		( new Ai_Check() )->init();
		( new Ai_Prompt_Rest() )->register();
	}
}
