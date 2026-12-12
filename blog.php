<?php
// Daily blog: /blog, /blog/<article>, /blog/feed.xml and /blog/sitemap.xml.
// The ERP (erp.hsmglobal.ca, Blog page) writes the articles; hsm-blog.php shows them inside this site's own page.
require __DIR__ . '/hsm-blog.php';

hsm_blog_serve([
    'customairequipment.com' => ['key' => 'hsk_53bf5820677c444a1d667dc330c847c7', 'name' => 'Custom Air Equipment'],
], '/privacy');
