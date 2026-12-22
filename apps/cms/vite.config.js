const path = require('path');
const { defineConfig } = require('vite');

module.exports = defineConfig({
  base: '/build/',
  publicDir: false,
  build: {
    manifest: true,
    outDir: 'public/build',
    emptyOutDir: false,
    rollupOptions: {
      input: {
        app: path.resolve(__dirname, 'assets/app.js'),
        'ui/flowbite': path.resolve(__dirname, 'assets/ui/flowbite.js'),
        'ui/tw_elements': path.resolve(__dirname, 'assets/ui/tw-elements.js'),
        'ui/fancybox': path.resolve(__dirname, 'assets/ui/fancybox.js'),
        'ui/js_libraries_demo': path.resolve(__dirname, 'assets/ui/js-libraries-demo.js'),
        'ui/highlight_preview': path.resolve(__dirname, 'assets/ui/highlight-preview.js'),
        'ui/highlight_github': path.resolve(__dirname, 'assets/ui/highlight-github.css.js'),
        'ui/prosemirror_editor': path.resolve(__dirname, 'assets/ui/prosemirror-editor.js'),
        'ui/markdown_preview': path.resolve(__dirname, 'assets/ui/markdown-preview.js'),
        'ui/vault_disk_node_preview_paste': path.resolve(__dirname, 'assets/ui/vault-disk-node-preview-paste.js'),
        'ui/vault_disk_node_body_paste': path.resolve(__dirname, 'assets/ui/vault-disk-node-body-paste.js'),
        'ui/vault_disk_node_md_block_insert': path.resolve(__dirname, 'assets/ui/vault-disk-node-md-block-insert.js'),
        'ui/disk_listing_file_actions': path.resolve(__dirname, 'assets/ui/disk-listing-file-actions.js'),
        'ui/disk_blog_feed_listing': path.resolve(__dirname, 'assets/ui/disk-blog-feed-listing.js'),
        'ui/mobile_capture_qr': path.resolve(__dirname, 'assets/ui/mobile-capture-qr.js'),
        'ui/mobile_capture_media': path.resolve(__dirname, 'assets/ui/mobile-capture-media.js'),
        'ui/pwa_register': path.resolve(__dirname, 'assets/ui/pwa-register.js'),
        'ui/acms_copy_plain_click': path.resolve(__dirname, 'assets/ui/acms-copy-plain-click.js'),
        'ui/home_page_hero_slider': path.resolve(__dirname, 'assets/ui/home-page-hero-slider.js'),
        'ui/storages_force_graph': path.resolve(__dirname, 'assets/ui/storages-force-graph.js'),
        'ui/header_pomodoro': path.resolve(__dirname, 'assets/ui/header-pomodoro.js'),
      },
    },
  },
});