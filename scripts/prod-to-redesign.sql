-- Apply the redesign's database changes to a fresh production dump.
--
-- Run it on the imported copy (Hostinger, or a local scratch DB), never on the
-- DreamHost production database. It is safe to run more than once.
-- Afterwards, run wp search-replace for the new site URL.
--
-- Everything else in the redesign (templates, parts, patterns, styles) lives in
-- the theme's files, not the database.

-- 1. Remove the old logo as a featured image (attachment 35 "new logo" and
--    1635 "cropped-new-logo.jpg"). These rows were 62 posts in June; any post
--    added since with the same logo is caught too. Production still has the
--    originals if they're ever needed.
DELETE FROM wp_fwtwtf_postmeta
WHERE meta_key = '_thumbnail_id' AND meta_value IN ('35', '1635');

-- 2. Activate the South Tabor theme.
UPDATE wp_fwtwtf_options SET option_value = 'southtabor'
WHERE option_name IN ('template', 'stylesheet');

-- 3. Activate only the plugins that are in the repo. This drops the ones removed
--    from it (worker, independent-analytics, advanced-accordion-block,
--    any-mobile-theme-switcher, velvet-blues-update-urls, widget-entries, wp-edit)
--    and the DreamHost-only dreamhost-panel-login.php.
UPDATE wp_fwtwtf_options SET option_value =
  'a:9:{i:0;s:19:"akismet/akismet.php";i:1;s:51:"all-in-one-wp-migration/all-in-one-wp-migration.php";i:2;s:58:"contact-form-7-to-database-extension/contact-form-7-db.php";i:3;s:36:"contact-form-7/wp-contact-form-7.php";i:4;s:33:"duplicate-post/duplicate-post.php";i:5;s:47:"email-address-encoder/email-address-encoder.php";i:6;s:37:"pdf-viewer-block/pdf-viewer-block.php";i:7;s:47:"really-simple-captcha/really-simple-captcha.php";i:8;s:27:"redirection/redirection.php";}'
WHERE option_name = 'active_plugins';

-- 4. Newsletter page (ID 588, /newsletter/): the South Tabor Crow. The issue list
--    is now the theme's southtabor/crow-issues block, which lists every PDF named
--    "...Crow-Issue-N...", so new issues appear when their PDF is uploaded. This
--    replaces the hand-kept list of issues 1-10; the 2013-2016 issues of the
--    original newsletter stay as a plain list below it.
UPDATE wp_fwtwtf_posts SET
  post_title = 'The South Tabor Crow',
  post_content = '<!-- wp:paragraph {"fontSize":"lead"} -->
<p class="has-lead-font-size">The <em>South Tabor Crow</em> is our neighborhood newsletter, published every few months with news, events and neighbors\' stories. Want to write for it or help deliver it? <a href="/contact/">Get in touch</a>.</p>
<!-- /wp:paragraph -->

<!-- wp:southtabor/crow-issues /-->

<!-- wp:heading -->
<h2 class="wp-block-heading">From the archive</h2>
<!-- /wp:heading -->

<!-- wp:paragraph -->
<p>Issues of the original <em>South Tabor Crow</em> and the earlier STNA newsletter:</p>
<!-- /wp:paragraph -->

<!-- wp:list -->
<ul class="wp-block-list"><!-- wp:list-item -->
<li><a href="/wp-content/uploads/2013/12/STNA-newsletter-20162.pdf">Spring 2016</a> (PDF)</li>
<!-- /wp:list-item -->

<!-- wp:list-item -->
<li><a href="/wp-content/uploads/2015/05/STNA-newsletter-final1.pdf">Spring 2015</a> (PDF)</li>
<!-- /wp:list-item -->

<!-- wp:list-item -->
<li><a href="/wp-content/uploads/2013/12/The-Crow_Winter-2013.pdf">Winter 2013</a> (PDF)</li>
<!-- /wp:list-item -->

<!-- wp:list-item -->
<li><a href="/wp-content/uploads/2013/12/The-Crow_June-2013.pdf">June 2013</a> (PDF)</li>
<!-- /wp:list-item --></ul>
<!-- /wp:list -->'
WHERE ID = 588 AND post_type = 'page';
