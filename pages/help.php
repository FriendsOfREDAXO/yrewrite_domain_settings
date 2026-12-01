<?php

/**
 * Help: the readme, rendered the way the core renders a .md subpage.
 *
 * A page of its own only for the screenshots: the readme links them relative
 * to the repository so GitHub shows them, and here they are pointed at the
 * copies in the public assets folder. The backend therefore loads nothing
 * from outside the installation.
 *
 * @var rex_addon $this
 */

$readme = str_replace('](assets/', '](' . $this->getAssetsUrl(''), rex_file::require($this->getPath('README.md')));

[$toc, $content] = rex_markdown::factory()->parseWithToc($readme, 2, 3, [
    rex_markdown::SOFT_LINE_BREAKS => false,
    rex_markdown::HIGHLIGHT_PHP => true,
]);

$fragment = new rex_fragment();
$fragment->setVar('content', $content, false);
$fragment->setVar('toc', $toc, false);
$content = $fragment->parse('core/page/docs.php');

$fragment = new rex_fragment();
$fragment->setVar('title', rex_i18n::msg('domain_settings_help'), false);
$fragment->setVar('body', $content, false);
echo $fragment->parse('core/page/section.php');
