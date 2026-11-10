<?php

/**
 * Frame for all subpages.
 *
 * @var rex_addon $this
 */

use FriendsOfRedaxo\DomainSettings\Backend;

echo rex_view::title(Backend::getNavigationTitle());

rex_be_controller::includeCurrentPageSubPath();
