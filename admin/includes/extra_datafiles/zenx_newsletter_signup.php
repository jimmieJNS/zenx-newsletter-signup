<?php
if (!defined('IS_ADMIN_FLAG') && PHP_SAPI !== 'cli') { die('Illegal Access'); }
if (!defined('FILENAME_ZENX_NEWSLETTER_SIGNUP')) define('FILENAME_ZENX_NEWSLETTER_SIGNUP', 'zenx_newsletter_signup');
if (!defined('TABLE_ZENX_NEWSLETTER_SIGNUPS')) define('TABLE_ZENX_NEWSLETTER_SIGNUPS', DB_PREFIX . 'zenx_newsletter_signups');
