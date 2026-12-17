<?php
/**
 * Template for displaying all single posts
 * 
 * enhanced with digital assets support
 */

get_header();

while ( have_posts() ) :
    the_post();
    
    // Get custom field values
    $small_infographic = get_post_meta( get_the_ID(), '_oped_small_infographic', true );
    $large_infographic = get_post_meta( get_the_ID(), '_oped_large_infographic', true );
    $audio_summary = get_post_meta( get_the_ID(), '_oped_audio_summary', true );
    $video_summary = get_post_meta( get_the_ID(), '_oped_video_summary', true );
    $quiz_embed = get_post_meta( get_the_ID(), '_oped_quiz_embed', true );
    $attached_document = get_post_meta( get_the_ID(), '_sla_attached_document', true );
    $author_bio = get_post_meta( get_the_ID(), '_oped_author_bio', true );
    $read_time = get_post_meta( get_the_ID(), '_oped_read_time', true );
    
    // Fallback for read time if not set
    if ( ! $read_time ) {
        $word_count = str_word_count( strip_tags( get_the_content() ) );
        $read_time = ceil( $word_count / 200 ); // Estimate 200 words per minute
    }

    // Determine Category/Type Label
    $post_type = get_post_type();
    $type_label = 'Article';
    $categories = get_the_category();
    if ( ! empty( $categories ) ) {
        $type_label = $categories[0]->name;
    } elseif ( $post_type !== 'post' ) {
        $type_obj = get_post_type_object( $post_type );
        $type_label = $type_obj->labels->singular_name;
    }

    // A Patient Downloads companion post gets the spotlight hero instead of
    // the classic image-background one below — see inc/patient-download-hero.php.
    // Presence of this meta key IS the signal; there is no separate toggle.
    $vpd_pdf_file = get_post_meta( get_the_ID(), '_vpd_pdf_file', true );
    $vpd_is_download_post = $vpd_pdf_file && file_exists( get_template_directory() . '/assets/downloads/' . $vpd_pdf_file );
?>

<article id="post-<?php the_ID(); ?>" <?php post_class('oped-article'); ?> style="margin-top: 0;">
    <?php if ( $vpd_is_download_post ) :
        vance_render_patient_download_hero( get_the_ID() );
    else : ?>
    <!-- Hero Section with Featured Image -->
    <!-- Hero Section with Featured Image -->
    <?php
    // Hero Settings
    $title_color = vance_get_theme_mod('vance_hero_title_color', '#ffffff');
    $title_size = vance_get_theme_mod('vance_hero_title_size', 52);

    $hero_bg = '';
    if ( has_post_thumbnail() ) {
        $hero_bg = get_the_post_thumbnail_url( get_the_ID(), 'full' );
    } else {
        // Default hero images
        if ( $post_type == 'research' ) $hero_bg = get_template_directory_uri() . '/assets/img/research_hero.png';
        elseif ( $post_type == 'news' ) $hero_bg = get_template_directory_uri() . '/assets/img/news_hero.png';
        else $hero_bg = get_template_directory_uri() . '/assets/img/opinion_hero.png';
    }

    // Left → right gradient overlay (Customizer: Content → Post Hero Overlay,
    // with optional per-main-category overrides). Solid colour on the left keeps
    // the title legible, fading to transparent on the right. Layered above the
    // image so it is one continuous full-bleed wash over the hero.
    $overlay_settings = function_exists( 'vance_resolve_post_overlay_settings' ) ? vance_resolve_post_overlay_settings( get_the_ID() ) : null;
    $overlay_gradient = function_exists( 'vance_post_hero_overlay_gradient' ) ? vance_post_hero_overlay_gradient( $overlay_settings ) : '';
    if ( $overlay_gradient !== '' ) {
        $overlay_css = "background-image: {$overlay_gradient}, url('" . esc_url($hero_bg) . "');";
    } else {
        $overlay_css = "background-image: url('" . esc_url($hero_bg) . "');";
    }
    
    // Common background properties
    $bg_props = "background-position: center center; background-size: cover; background-repeat: no-repeat;";
    ?>
    <section class="oped-hero" style="height: 300px; min-height: 0; display: flex; align-items: center; position: relative; padding: 0; overflow: hidden; margin-top: 0;">
        <div class="oped-hero-image" style="position: absolute; top: 0; left: 0; right: 0; bottom: 0; <?php echo $overlay_css . ' ' . $bg_props; ?> z-index: 1;"></div>

        <div class="container" style="position: relative; z-index: 2; padding: 0 20px;">
            <div class="oped-hero-content">
                <?php // Article meta relocated to the dedicated header bar below the hero (all-screens redesign). ?>

                <h1 class="oped-title" style="color: <?php echo esc_attr($title_color); ?>; font-size: 40px; text-shadow: none;"><?php the_title(); ?></h1>

            </div>
        </div>
    </section>
    <?php endif; // $vpd_is_download_post ?>

    <?php
    // The inner category nav bar is deliberately NOT here. On an article it sat
    // between the hero and the header bar, pushing the piece the reader came
    // for further down, and it duplicates what the sidebar now offers: the
    // "Explore" panel further down this template lists the same categories from
    // the same vance_inner_nav_categories() source. The bar belongs to category
    // archives, which is where it still renders.
    ?>

    <?php
    // =========================================================================
    // ARTICLE HEADER BAR (all-screens redesign)
    // Key meta (category · date · read time · author), placed directly under
    // the hero so it's at the top on every device. Save Article, the
    // sub-category chips and the tag chips moved out of this bar and into the
    // sidebar; the Save button keeps a slim sticky companion that follows the
    // reader, and that bar is still triggered by this header scrolling away.
    // =========================================================================
    $va_logged_in = is_user_logged_in();
    $va_is_saved  = ( $va_logged_in && function_exists( 'vance_is_bookmarked' ) ) ? vance_is_bookmarked() : false;
    $va_nonce     = wp_create_nonce( 'vance_dashboard_nonce' );
    $va_btn_attrs = 'data-post-id="' . esc_attr( get_the_ID() ) . '" data-nonce="' . esc_attr( $va_nonce ) . '" data-logged-in="' . ( $va_logged_in ? '1' : '0' ) . '"';

    // Sub-categories: any category on this post that has a parent in the WP
    // category hierarchy (i.e. it's a child term). The primary category
    // already appears as the chip above, so we don't repeat it here.
    $va_sub_categories = array();
    $va_all_cats = get_the_category();
    if ( ! empty( $va_all_cats ) ) {
        foreach ( $va_all_cats as $va_c ) {
            if ( ! empty( $va_c->parent ) ) {
                $va_sub_categories[] = $va_c;
            }
        }
    }
    $va_post_tags = get_the_tags();
    if ( ! is_array( $va_post_tags ) ) { $va_post_tags = array(); }
    ?>
    <style>
        .va-article-header { background:#fff; border-bottom:1px solid #2f4f6f; }
        .va-article-header .container { display:flex; align-items:center; justify-content:space-between; gap:16px; flex-wrap:wrap; padding-top:16px; padding-bottom:16px; }
        .va-article-meta { display:flex; align-items:center; gap:10px; flex-wrap:wrap; font-size:14px; color:#64748b; }
        .va-article-meta .va-cat { background:#8e7dbe; color:#fff; font-weight:700; font-size:12px; text-transform:uppercase; letter-spacing:.04em; padding:5px 10px; border-radius:var(--radius-control, 6px); }
        .va-article-meta .va-sep { color:#cbd5e1; }
        .va-article-meta .va-author { display:inline-flex; align-items:center; gap:8px; color:#334155; font-weight:600; }
        .va-article-meta .va-author img { width:26px; height:26px; border-radius:50%; }
        /* Sub-category + tag chips. They used to sit in the header bar above;
           they now live in the sidebar's Topics & Tags card, so the selectors
           are scoped to that card rather than to .va-article-meta. */
        .va-tt-list { display:flex; flex-wrap:wrap; gap:8px; }
        .va-tt-chip { display:inline-block; padding:4px 10px; border-radius:var(--radius-control, 6px); font-size:12px; font-weight:600; text-decoration:none; line-height:1.4; transition:filter .15s ease, background .15s ease, color .15s ease, border-color .15s ease; }
        .va-tt-chip--cat { color:#fff; }
        .va-tt-chip--cat:hover { filter:brightness(0.92); color:#fff; }
        .va-tt-chip--tag { background:#f1f5f9; color:#334155; border:1px solid #e2e8f0; font-weight:500; }
        .va-tt-chip--tag:hover { background:var(--primary-color, #008080); color:#fff; border-color:var(--primary-color, #008080); }
        .vance-save-btn { display:inline-flex; align-items:center; gap:8px; background:var(--primary-color,#008080); color:#fff; border:none; border-radius:var(--radius-control, 6px); padding:12px 20px; font-weight:700; font-size:15px; line-height:1; cursor:pointer; white-space:nowrap; transition:background .2s, transform .1s, opacity .2s; }
        .vance-save-btn.is-saved { background:#10B981; }
        .vance-save-btn:hover { filter:brightness(0.96); }
        .vance-save-btn:active { transform:scale(.97); }
        .vance-save-btn .va-save-icon { font-size:18px; }
        /* In the Share This Article card the Save button is the card's own
           full-width action, sitting above the share icons. */
        .oped-share-section .va-save-main { display:flex; width:100%; justify-content:center; margin-bottom:14px; }

        /* Slim sticky Save bar — revealed once the header scrolls out of view. */
        .va-sticky-save { position:fixed; top:0; left:0; right:0; z-index:997; background:#fff; border-bottom:1px solid #2f4f6f; box-shadow:0 2px 12px rgba(15,23,42,.08); transform:translateY(-100%); transition:transform .25s ease; }
        .va-sticky-save.is-visible { transform:translateY(0); }
        .va-sticky-save .container { display:flex; align-items:center; justify-content:space-between; gap:12px; padding-top:10px; padding-bottom:10px; }
        .va-sticky-save .va-sticky-title { font-weight:700; color:#0f172a; font-size:14px; overflow:hidden; text-overflow:ellipsis; white-space:nowrap; }
        .va-sticky-save .vance-save-btn { padding:9px 16px; font-size:14px; flex:0 0 auto; }

        @media (max-width:767.98px) {
            .va-sticky-save { top:70px; } /* sit below the fixed mobile site header */
            .va-article-header .container { gap:12px; }
            .va-article-meta { font-size:13px; gap:8px; width:100%; }
        }
        @media (prefers-reduced-motion: reduce) { .va-sticky-save { transition:none; } }
    </style>

    <?php
    // Patient Downloads companion posts skip the whole meta bar (category
    // chip, date, read time, author, sub-cats/tags) and Save Article, the
    // same $vpd_is_download_post gate used throughout this template. With
    // both gone there is nothing left in this section to render.
    if ( ! $vpd_is_download_post ) :
    ?>
    <section class="va-article-header">
        <div class="container">
            <div class="va-article-meta">
                <span class="va-cat" style="background: <?php echo esc_attr( vance_post_eyebrow_color( get_the_ID() ) ); ?>;"><?php echo esc_html( $type_label ); ?></span>
                <span class="va-date"><?php echo esc_html( get_the_date( 'F j, Y' ) ); ?></span>
                <span class="va-sep" aria-hidden="true">·</span>
                <span class="va-read"><?php echo esc_html( $read_time ); ?> min read</span>
                <span class="va-sep" aria-hidden="true">·</span>
                <span class="va-author">
                    <?php echo get_avatar( get_the_author_meta( 'ID' ), 26 ); ?>
                    <span><?php the_author(); ?></span>
                </span>
                <?php // Sub-category and tag chips live in the sidebar's Topics & Tags card. ?>
            </div>
            <?php // Save Article lives in the sidebar's Share This Article card. ?>
        </div>
    </section>
    <?php endif; ?>

    <?php
    // Patient Downloads companion posts skip Save Article entirely (the
    // handout itself is the thing to keep, via the PDF download, not a
    // bookmark), so the sticky bar that exists only to keep that button
    // reachable while scrolled has nothing left to show either.
    if ( ! $vpd_is_download_post ) :
    ?>
    <div class="va-sticky-save" hidden>
        <div class="container">
            <span class="va-sticky-title"><?php echo esc_html( get_the_title() ); ?></span>
            <button class="vance-save-btn va-save-sticky<?php echo $va_is_saved ? ' is-saved' : ''; ?>" aria-pressed="<?php echo $va_is_saved ? 'true' : 'false'; ?>" <?php echo $va_btn_attrs; ?>>
                <span class="va-save-icon" aria-hidden="true"><?php echo $va_is_saved ? '★' : '☆'; ?></span>
                <span class="va-save-text"><?php echo $va_is_saved ? 'Saved' : 'Save'; ?></span>
            </button>
        </div>
    </div>
    <?php endif; ?>

    <script>
    jQuery(function($){
        // Keep every Save button on the page (header + sticky) in sync.
        function vaSetSaved(saved){
            $('.vance-save-btn').each(function(){
                var b = $(this);
                b.toggleClass('is-saved', saved).attr('aria-pressed', saved ? 'true' : 'false');
                b.find('.va-save-icon').html(saved ? '★' : '☆');
                var full = ! b.hasClass('va-save-sticky');
                b.find('.va-save-text').text(saved ? 'Saved' : (full ? 'Save Article' : 'Save'));
            });
        }

        $(document).on('click', '.vance-save-btn', function(e){
            e.preventDefault();
            var btn = $(this);
            if (btn.attr('data-logged-in') !== '1') {
                if (typeof openGuestModal === 'function') { openGuestModal(); }
                else { alert('Please log in to save articles.'); }
                return;
            }
            $('.vance-save-btn').css('opacity', '0.7');
            $.post('<?php echo esc_js( admin_url( 'admin-ajax.php' ) ); ?>', {
                action: 'vance_toggle_bookmark',
                post_id: btn.attr('data-post-id'),
                nonce: btn.attr('data-nonce')
            }, function(res){
                $('.vance-save-btn').css('opacity', '1');
                if (res && res.success) { vaSetSaved(res.data.action === 'added'); }
                else { alert('Error: ' + (res && res.data ? res.data : 'could not save')); }
            });
        });

        // A visitor chose "save this for later" in the popup (inc/visitor-popups.php)
        // and came back signed in. Save the article they asked for, once.
        (function(){
            var want = null;
            try { want = JSON.parse(window.sessionStorage.getItem('vanceSaveAfterJoin')); } catch (e) {}
            var btn = $('.vance-save-btn').first();
            if (!want || !btn.length || btn.attr('data-logged-in') !== '1' || String(want.id) !== btn.attr('data-post-id')) { return; }
            try { window.sessionStorage.removeItem('vanceSaveAfterJoin'); } catch (e) {}
            if (!btn.hasClass('is-saved') && Date.now() - Number(want.at) < 60 * 60 * 1000) { btn.trigger('click'); }
        })();

        // Reveal the slim sticky Save bar once the header bar scrolls out of view.
        var header = document.querySelector('.va-article-header');
        var sticky = document.querySelector('.va-sticky-save');
        if (header && sticky && 'IntersectionObserver' in window) {
            new IntersectionObserver(function(entries){
                entries.forEach(function(en){
                    if (en.isIntersecting) {
                        sticky.classList.remove('is-visible');
                        window.setTimeout(function(){ if (!sticky.classList.contains('is-visible')) sticky.hidden = true; }, 250);
                    } else {
                        sticky.hidden = false;
                        window.requestAnimationFrame(function(){ sticky.classList.add('is-visible'); });
                    }
                });
            }, { threshold: 0 }).observe(header);
        }
    });
    </script>

    <!-- Main Content Area -->
    <section class="oped-content-section">
        <div class="container">
            <div class="oped-layout">

                <!-- Primary Content Column -->
                <div class="oped-main-content">

                    <!-- Article Body -->
                    <div class="oped-article-body has-article-title">
                        <?php
                        // The post title repeated at the top of the reading column.
                        // Deliberately NOT a heading element: the hero
                        // <h1 class="oped-title"> above stays the page's only H1,
                        // so this is a <div> styled to match that H1's typography.
                        ?>
                        <div class="va-article-title"><?php the_title(); ?></div>
                        <?php
                        // Prints nothing unless a clinician has been recorded
                        // against this post — see inc/medical-review.php.
                        if ( function_exists( 'vance_render_medical_review_line' ) ) {
                            vance_render_medical_review_line();
                        }
                        ?>
                        <?php the_content(); ?>
                        <?php
                        // Second, identical-style download CTA for a Patient
                        // Downloads companion post — see inc/patient-download-hero.php.
                        if ( $vpd_is_download_post ) {
                            echo vance_patient_download_cta_button( get_template_directory_uri() . '/assets/downloads/' . $vpd_pdf_file ); // phpcs:ignore WordPress.Security.EscapeOutput — escapes internally.
                        }
                        // Links to the condition pillar page(s) this article is
                        // about. Silent when no condition was confidently
                        // identified — see inc/article-conditions.php.
                        if ( function_exists( 'vance_render_article_conditions' ) ) {
                            vance_render_article_conditions();
                        }
                        // Single contextual link back to this article's own
                        // category archive — see inc/article-conditions.php
                        // (audit cluster F1: four whole clusters, 79 articles,
                        // had zero of these).
                        if ( function_exists( 'vance_render_article_category_link' ) ) {
                            vance_render_article_category_link();
                        }
                        // Up to 3 sibling articles sharing this one's primary
                        // condition (audit cluster F4).
                        if ( function_exists( 'vance_render_related_articles' ) ) {
                            vance_render_related_articles();
                        }
                        ?>
                    </div>

                    <!-- Large Infographic Section -->
                    <?php if ( $large_infographic ) : ?>
                        <div class="oped-asset oped-infographic-large">
                            <div class="oped-asset-header">
                                <span class="oped-asset-icon">
                                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                        <rect x="3" y="3" width="18" height="18" rx="2" ry="2"></rect>
                                        <circle cx="8.5" cy="8.5" r="1.5"></circle>
                                        <polyline points="21 15 16 10 5 21"></polyline>
                                    </svg>
                                </span>
                                <h3>Infographic</h3>
                            </div>
                            <div class="oped-asset-content">
                                <?php 
                                $large_img = wp_get_attachment_image_src( $large_infographic, 'full' );
                                if ( $large_img ) : ?>
                                    <a href="<?php echo esc_url( $large_img[0] ); ?>" class="oped-infographic-link infographic-popup-link" data-large-src="<?php echo esc_url( $large_img[0] ); ?>">
                                        <img src="<?php echo esc_url( $large_img[0] ); ?>" alt="Infographic" class="oped-infographic-img">
                                        <span class="oped-expand-hint">
                                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                                <polyline points="15 3 21 3 21 9"></polyline>
                                                <polyline points="9 21 3 21 3 15"></polyline>
                                                <line x1="21" y1="3" x2="14" y2="10"></line>
                                                <line x1="3" y1="21" x2="10" y2="14"></line>
                                            </svg>
                                            Click to enlarge
                                        </span>
                                    </a>
                                <?php endif; ?>
                            </div>
                        </div>
                    <?php endif; ?>

                    <!-- Video Summary Section -->
                    <?php if ( $video_summary ) : ?>
                        <div class="oped-asset oped-video-summary">
                            <div class="oped-asset-header">
                                <span class="oped-asset-icon oped-icon-video">
                                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                        <polygon points="23 7 16 12 23 17 23 7"></polygon>
                                        <rect x="1" y="5" width="15" height="14" rx="2" ry="2"></rect>
                                    </svg>
                                </span>
                                <h3>Video Summary</h3>
                            </div>
                            <div class="oped-asset-content">
                                <div class="oped-video-wrapper">
                                    <?php 
                                    // Check if it's a URL or embed code
                                    if ( filter_var( $video_summary, FILTER_VALIDATE_URL ) ) {
                                        echo wp_oembed_get( $video_summary );
                                    } else {
                                        echo wp_kses_post( $video_summary );
                                    }
                                    ?>
                                </div>
                            </div>
                        </div>
                    <?php endif; ?>

                     <!-- Quiz moved to sidebar -->

                    <!-- Author Bio -->
                    <?php if ( $author_bio || get_the_author_meta('description') ) : ?>
                        <div class="oped-author-bio-section">
                            <div class="oped-bio-header">
                                <div class="oped-bio-avatar">
                                    <?php echo get_avatar( get_the_author_meta('ID'), 80 ); ?>
                                </div>
                                <div class="oped-bio-info">
                                    <span class="oped-bio-label">About the Author</span>
                                    <h4><?php the_author(); ?></h4>
                                </div>
                            </div>
                            <p class="oped-bio-text">
                                <?php echo $author_bio ? esc_html( $author_bio ) : esc_html( get_the_author_meta('description') ); ?>
                            </p>
                        </div>
                    <?php endif; ?>

                    <div class="va-article-disclaimer" style="margin-top:40px; padding:20px 24px; background:#e4def4; border-left:4px solid #8e7dbe; font-size:14px; line-height:1.75; color:#475569;">
                        <?php
                        // Crisis signposting: shown on any article an editor tags 'mental-health'.
                        if ( has_tag( 'mental-health' ) ) :
                        ?>
                            <p style="margin:0 0 12px;"><strong style="color:var(--secondary-color);">If you are struggling.</strong> You can call Samaritans free on 116 123, day or night. If you are in immediate danger, call 999.</p>
                        <?php endif; ?>
                        <strong style="color:var(--secondary-color);">For general information only.</strong> This article is for general information and is not a substitute for professional medical advice, diagnosis or treatment. It reflects the best available evidence at the time of writing and may not capture the most recent developments. Always talk to your GP, pharmacist or health team before acting on anything you read here, and never disregard professional advice or delay seeking it because of something on this site.
                        <p style="margin:12px 0 0;"><strong style="color:var(--secondary-color);">Who publishes this hub.</strong> Vance Medical Hub is published by Vance Medical Ltd, which makes foods for special medical purposes (FSMPs). Some articles discuss nutrients, research or types of product related to what we make. Our articles do not recommend any product, including our own, and where we mention our products we identify this clearly. Foods for special medical purposes must be used under medical supervision.</p>
                        <?php
                        // Editorials (formerly Op-Eds) argue a position, so say whose position it is.
                        if ( in_category( 'gastro-editorials' ) ) :
                        ?>
                            <p style="margin:12px 0 0;"><strong style="color:var(--secondary-color);">This is an editorial.</strong> It sets out a position. It is the view of the Vance Medical Hub editorial team, based on the evidence cited. Other experts may hold a different view.</p>
                        <?php endif; ?>
                        <div style="margin-top:12px; font-size:12.5px; color:#475569;">
                            <?php
                            $vance_reviewer = get_post_meta( get_the_ID(), '_oped_medical_reviewer', true );
                            if ( $vance_reviewer ) {
                                echo 'Medically reviewed by ' . esc_html( $vance_reviewer ) . ' &middot; ';
                            }
                            echo 'Last updated ' . esc_html( get_the_modified_date( 'j F Y' ) );
                            ?>
                        </div>
                    </div>

                </div>

                <!-- Sidebar Column -->
                <aside class="oped-sidebar">
<?php do_action( 'vance_article_sidebar_top' ); // Flush left on purpose: indentation before the tag would be output on every article. ?>

                    <?php // Save Article lives in the Share This Article card below; the header bar keeps only the meta line. ?>

                    <?php
                    // Sibling handout links, moved here from the hero's white
                    // band now that the hero is pinned to the same 300px band
                    // a regular article uses — see the note on
                    // vance_render_patient_download_hero() in
                    // inc/patient-download-hero.php.
                    if ( $vpd_is_download_post ) {
                        vance_render_patient_download_sidebar( get_the_ID() );
                    }
                    ?>

                     <!-- Attached Document -->
                    <?php if ( $attached_document ) : ?>
                        <div class="oped-sidebar-block oped-document-download">
                            <h4>
                                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                    <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path>
                                    <polyline points="7 10 12 15 17 10"></polyline>
                                    <line x1="12" y1="15" x2="12" y2="3"></line>
                                </svg>
                                Download Source Material
                            </h4>
                            <div class="oped-sidebar-content">
                                <?php 
                                $doc_url = wp_get_attachment_url( $attached_document );
                                $doc_filename = basename( get_attached_file( $attached_document ) );
                                if ( $doc_url ) : ?>
                                    <div class="download-placeholder-card" style="margin-bottom: 12px; height: 120px; background: #f3f4f6; border-radius: var(--radius-surface, 14px); display: flex; align-items: center; justify-content: center; border: 1px dashed #cbd5e1;">
                                        <svg width="48" height="48" viewBox="0 0 24 24" fill="none" stroke="#94a3b8" stroke-width="1.5">
                                            <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path>
                                            <polyline points="14 2 14 8 20 8"></polyline>
                                        </svg>
                                    </div>
                                    <a href="<?php echo esc_url( $doc_url ); ?>" target="_blank" class="download-button" style="display: flex; align-items: center; gap: 10px; padding: 12px; background: var(--primary-color); border-radius: var(--radius-control, 6px); text-decoration: none; color: white; font-weight: 500;">
                                        <span style="flex: 1; overflow: hidden; text-overflow: ellipsis; white-space: nowrap;"><?php echo esc_html( $doc_filename ); ?></span>
                                        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                            <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path>
                                            <polyline points="7 10 12 15 17 10"></polyline>
                                            <line x1="12" y1="15" x2="12" y2="3"></line>
                                        </svg>
                                    </a>
                                <?php endif; ?>
                            </div>
                        </div>
                    <?php endif; ?>

                    <!-- Small Infographic -->
                    <?php if ( $small_infographic ) : ?>
                        <div class="oped-sidebar-block oped-infographic-small">
                            <h4>Quick Infographic</h4>
                            <div class="oped-sidebar-content">
                                <?php 
                                $small_img = wp_get_attachment_image_src( $small_infographic, 'medium' );
                                if ( $small_img ) : 
                                    $large_url = '';
                                    if ( $large_infographic ) {
                                        $large_url = wp_get_attachment_url( $large_infographic );
                                    }
                                    $link_url = $large_url ? esc_url( $large_url ) : '#';
                                ?>
                                    <a href="<?php echo $link_url; ?>" class="infographic-popup-link" data-large-src="<?php echo $link_url; ?>">
                                        <img src="<?php echo esc_url( $small_img[0] ); ?>" alt="Quick Infographic" style="width: 100%; border-radius: var(--radius-surface, 14px);">
                                    </a>
                                <?php endif; ?>
                            </div>
                        </div>
                    <?php endif; ?>

                     <!-- Quiz Section (now in sidebar) -->
                     <?php 
                     $quiz_data = get_post_meta( get_the_ID(), '_oped_quiz_data', true );
                     if ( $quiz_data || $quiz_embed ) : ?>
                        <div class="oped-sidebar-block oped-quiz-sidebar">
                            <h4>
                                 <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                     <rect x="2" y="3" width="20" height="14" rx="2" ry="2"></rect>
                                     <line x1="8" y1="21" x2="16" y2="21"></line>
                                     <line x1="12" y1="17" x2="12" y2="21"></line>
                                 </svg>
                                 Flash Card App
                             </h4>
                             <div class="oped-sidebar-content">
                                 <?php if ( $quiz_data ) : ?>
                                     <div class="quiz-widget" data-quiz='<?php echo esc_attr( $quiz_data ); ?>'>
                                         <div class="quiz-widget-header">
                                             <h4><span class="dashicons dashicons-welcome-learn-more"></span> Review Cards</h4>
                                         </div>
                                        <div class="quiz-progress">
                                            <div class="quiz-progress-bar"></div>
                                        </div>
                                        <div class="quiz-widget-body">
                                            <!-- Quiz injected by JS -->
                                        </div>
                                    </div>
                                <?php elseif ( $quiz_embed ) : ?>
                                    <div class="oped-quiz-wrapper-sidebar">
                                        <?php echo $quiz_embed; // Removed wp_kses_post to allow Quizlet iframes ?>
                                    </div>
                                <?php endif; ?>
                            </div>
                        </div>
                    <?php endif; ?>

                    <!-- Audio Summary -->
                    <?php if ( $audio_summary ) : ?>
                        <div class="oped-sidebar-block oped-audio-summary">
                            <h4>
                                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                    <path d="M3 18v-6a9 9 0 0 1 18 0v6"></path>
                                    <path d="M21 19a2 2 0 0 1-2 2h-1a2 2 0 0 1-2-2v-3a2 2 0 0 1 2-2h3zM3 19a2 2 0 0 0 2 2h1a2 2 0 0 0 2-2v-3a2 2 0 0 0-2-2H3z"></path>
                                </svg>
                                Listen to Summary
                            </h4>
                            <div class="oped-sidebar-content">
                                <div class="oped-audio-player">
                                    <?php 
                                    $audio_url = wp_get_attachment_url( $audio_summary );
                                    if ( $audio_url ) : ?>
                                        <audio controls style="width: 100%;">
                                            <source src="<?php echo esc_url( $audio_url ); ?>" type="audio/mpeg">
                                            Your browser does not support the audio element.
                                        </audio>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                    <?php endif; ?>
                    

                    <!-- Share Section -->
                    <div class="oped-sidebar-block oped-share-section">
                        <h4>Share This Article</h4>
                        <?php
                        // Save Article sits at the top of this card. Patient
                        // Downloads companion posts have no Save button at all
                        // (the handout PDF is the thing to keep, not a
                        // bookmark), the same $vpd_is_download_post gate the
                        // header bar and the sticky bar use.
                        if ( ! $vpd_is_download_post ) : ?>
                            <button class="vance-save-btn va-save-main<?php echo $va_is_saved ? ' is-saved' : ''; ?>" aria-pressed="<?php echo $va_is_saved ? 'true' : 'false'; ?>" <?php echo $va_btn_attrs; ?>>
                                <span class="va-save-icon" aria-hidden="true"><?php echo $va_is_saved ? '★' : '☆'; ?></span>
                                <span class="va-save-text"><?php echo $va_is_saved ? 'Saved' : 'Save Article'; ?></span>
                            </button>
                        <?php endif; ?>
                        <div class="oped-share-buttons">
                            <a href="https://x.com/intent/tweet?url=<?php echo urlencode( get_permalink() ); ?>&text=<?php echo urlencode( get_the_title() ); ?>" 
                               target="_blank" class="oped-share-btn oped-share-twitter" aria-label="Share on X">
                                <svg width="18" height="18" viewBox="0 0 24 24" fill="currentColor">
                                    <path d="M18.244 2.25h3.308l-7.227 8.26 8.502 11.24H16.17l-5.214-6.817L4.99 21.75H1.68l7.73-8.835L1.254 2.25H8.08l4.713 6.231zm-1.161 17.52h1.833L7.084 4.126H5.117z"/>
                                </svg>
                            </a>
                            <a href="https://www.linkedin.com/shareArticle?mini=true&url=<?php echo urlencode( get_permalink() ); ?>&title=<?php echo urlencode( get_the_title() ); ?>" 
                               target="_blank" class="oped-share-btn oped-share-linkedin" aria-label="Share on LinkedIn">
                                <svg width="18" height="18" viewBox="0 0 24 24" fill="currentColor">
                                    <path d="M20.447 20.452h-3.554v-5.569c0-1.328-.027-3.037-1.852-3.037-1.853 0-2.136 1.445-2.136 2.939v5.667H9.351V9h3.414v1.561h.046c.477-.9 1.637-1.85 3.37-1.85 3.601 0 4.267 2.37 4.267 5.455v6.286zM5.337 7.433c-1.144 0-2.063-.926-2.063-2.065 0-1.138.92-2.063 2.063-2.063 1.14 0 2.064.925 2.064 2.063 0 1.139-.925 2.065-2.064 2.065zm1.782 13.019H3.555V9h3.564v11.452zM22.225 0H1.771C.792 0 0 .774 0 1.729v20.542C0 23.227.792 24 1.771 24h20.451C23.2 24 24 23.227 24 22.271V1.729C24 .774 23.2 0 22.222 0h.003z"/>
                                </svg>
                            </a>
                            <a href="mailto:?subject=<?php echo rawurlencode( get_the_title() ); ?>&body=<?php echo rawurlencode( get_permalink() ); ?>" 
                               class="oped-share-btn oped-share-email" aria-label="Share via Email">
                                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                    <path d="M4 4h16c1.1 0 2 .9 2 2v12c0 1.1-.9 2-2 2H4c-1.1 0-2-.9-2-2V6c0-1.1.9-2 2-2z"></path>
                                    <polyline points="22,6 12,13 2,6"></polyline>
                                </svg>
                            </a>
                            <button class="oped-share-btn oped-share-copy" 
                                onclick="navigator.clipboard.writeText('<?php echo esc_js( get_permalink() ); ?>'); this.classList.add('copied'); setTimeout(() => this.classList.remove('copied'), 2000);" 
                                aria-label="Copy link">
                                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                    <rect x="9" y="9" width="13" height="13" rx="2" ry="2"></rect>
                                    <path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"></path>
                                </svg>
                            </button>
                        </div>
                    </div>

                    <?php
                    // Topics & Tags — the sub-category and tag chips that used
                    // to run along the article header bar. Both lists are built
                    // above; the card renders only if at least one has entries,
                    // and Patient Downloads companion posts skip it with the
                    // rest of the article meta.
                    if ( ! $vpd_is_download_post && ( ! empty( $va_sub_categories ) || ! empty( $va_post_tags ) ) ) : ?>
                        <div class="oped-sidebar-block oped-topics-tags">
                            <h4>
                                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20.59 13.41l-7.17 7.17a2 2 0 0 1-2.83 0L2 12V2h10l8.59 8.59a2 2 0 0 1 0 2.82z"/><line x1="7" y1="7" x2="7.01" y2="7"/></svg>
                                <?php esc_html_e( 'Topics & Tags', 'vance-health-hub' ); ?>
                            </h4>
                            <div class="oped-sidebar-content">
                                <div class="va-tt-list">
                                    <?php foreach ( $va_sub_categories as $va_sc ) : ?>
                                        <a href="<?php echo esc_url( get_category_link( $va_sc->term_id ) ); ?>" class="va-tt-chip va-tt-chip--cat" style="background: <?php echo esc_attr( vance_post_eyebrow_color( get_the_ID() ) ); ?>;"><?php echo esc_html( $va_sc->name ); ?></a>
                                    <?php endforeach; ?>
                                    <?php foreach ( $va_post_tags as $va_t ) : ?>
                                        <a href="<?php echo esc_url( get_tag_link( $va_t->term_id ) ); ?>" class="va-tt-chip va-tt-chip--tag">#<?php echo esc_html( $va_t->name ); ?></a>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                        </div>
                    <?php endif; ?>

                    <!-- VANCE-Ai: opens the shared chat (assets/js/vance-askai.js),
                         which is enqueued site-wide, so this needs no extra assets. -->
                    <div class="oped-sidebar-block oped-askai-widget">
                        <h4>
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 3l1.9 5.1L19 10l-5.1 1.9L12 17l-1.9-5.1L5 10l5.1-1.9L12 3z"/><path d="M18 15l.8 2.2L21 18l-2.2.8L18 21l-.8-2.2L15 18l2.2-.8z"/></svg>
                            <?php esc_html_e( 'Ask VANCE-Ai', 'vance-health-hub' ); ?>
                        </h4>
                        <div class="oped-sidebar-content">
                            <p><?php esc_html_e( 'Not sure about a term or a finding in this article? Ask and get it explained using this hub\'s own library.', 'vance-health-hub' ); ?></p>
                            <button type="button" class="oped-askai-widget__btn" data-vance-askai-open>
                                <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 3l1.9 5.1L19 10l-5.1 1.9L12 17l-1.9-5.1L5 10l5.1-1.9L12 3z"/></svg>
                                <?php esc_html_e( 'Ask about this article', 'vance-health-hub' ); ?>
                            </button>
                            <p class="oped-askai-widget__hint"><?php esc_html_e( 'Tip: highlight any word or passage as you read to ask about it directly.', 'vance-health-hub' ); ?></p>
                        </div>
                    </div>

                    <!-- Related Articles -->
                    <?php
                    // EXPLORE — the article page's replacement for the inner
                    // category nav bar, which now renders on category archives
                    // only. Same categories, same order, from the shared
                    // vance_inner_nav_categories(), so the two can never offer
                    // different destinations.
                    //
                    // Rendered as a 2 x 4 grid of equal buttons: the sidebar
                    // gives ~292px of content width, and at two across each
                    // button has ~140px, which is enough for the longest
                    // category name on two wrapped lines. Grid stretch keeps
                    // every button the height of the tallest, so the block
                    // stays even however the labels break.
                    $va_jump_cats = function_exists( 'vance_inner_nav_categories' )
                        ? vance_inner_nav_categories()
                        : array();
                    $va_jump_current = get_the_category();
                    $va_jump_current = ! empty( $va_jump_current ) ? (int) $va_jump_current[0]->term_id : 0;
                    if ( ! empty( $va_jump_cats ) ) : ?>
                    <div class="oped-sidebar-block va-jump-block">
                        <h4>
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="vertical-align: middle; margin-right: 6px;">
                                <circle cx="12" cy="12" r="10"></circle>
                                <polygon points="16.24 7.76 14.12 14.12 7.76 16.24 9.88 9.88 16.24 7.76"></polygon>
                            </svg>
                            <?php esc_html_e( 'Explore', 'vance-health-hub' ); ?>
                        </h4>
                        <div class="oped-sidebar-content">
                            <nav class="va-jump-grid" aria-label="<?php esc_attr_e( 'Browse other categories', 'vance-health-hub' ); ?>">
                                <?php foreach ( $va_jump_cats as $va_jump_cat ) :
                                    $va_jump_is_current = ( $va_jump_current === (int) $va_jump_cat->term_id );
                                ?>
                                    <a class="va-jump-btn<?php echo $va_jump_is_current ? ' is-current' : ''; ?>"
                                       href="<?php echo esc_url( get_category_link( $va_jump_cat->term_id ) ); ?>"
                                       <?php echo $va_jump_is_current ? 'aria-current="page"' : ''; ?>>
                                        <?php echo esc_html( $va_jump_cat->name ); ?>
                                    </a>
                                <?php endforeach; ?>
                            </nav>
                        </div>
                    </div>
                    <?php endif; ?>

                    <!-- Featured Discount -->
                    <?php if ( function_exists( 'vance_render_featured_discount' ) ) :
                        // A Customizer pick (plan §8's three-slot picker) wins over the
                        // automatic by-topic pick; 0 means "let the page decide".
                        $va_discount_pick = (int) vance_get_theme_mod( 'vance_discount_featured_sidebar', 0 );
                        $va_discount_html = $va_discount_pick
                            ? vance_render_featured_discount( 'pick', array( 'post_id' => $va_discount_pick ) )
                            : vance_render_featured_discount( 'auto' );
                        if ( $va_discount_html ) : ?>
                            <div class="oped-sidebar-block oped-featured-discount">
                                <?php echo $va_discount_html; // phpcs:ignore WordPress.Security.EscapeOutput — vance_render_featured_discount() escapes internally. ?>
                            </div>
                        <?php endif;
                    endif;
                    // A hook rather than a second sidebar block hand-typed here for the
                    // next feature — see plan §5's note on this insertion point.
                    do_action( 'vance_article_sidebar' );
                    ?>

                    <div class="oped-sidebar-block oped-related-articles">
                        <h4>Related Articles</h4>
                        <div class="oped-sidebar-content">
                            <?php
                            $related = new WP_Query( array(
                                'post_type' => $post_type,
                                'posts_per_page' => 3,
                                'post__not_in' => array( get_the_ID() ),
                                'orderby' => 'rand',
                            ) );
                            
                            if ( $related->have_posts() ) :
                                while ( $related->have_posts() ) : $related->the_post();
                            ?>
                                <a href="<?php the_permalink(); ?>" class="oped-related-item" data-vhh-post-id="<?php echo (int) get_the_ID(); ?>">
                                    <div class="oped-related-thumb" style="background-image: url('<?php echo get_the_post_thumbnail_url(get_the_ID(), 'thumbnail'); ?>'); background-size: cover;"></div>
                                    <div class="oped-related-info">
                                        <span class="oped-related-title"><?php the_title(); ?></span>
                                        <span class="oped-related-date"><?php echo get_the_date('M j'); ?></span>
                                    </div>
                                </a>
                            <?php 
                                endwhile;
                                wp_reset_postdata();
                            else :
                            ?>
                                <a href="#" class="oped-related-item">
                                    <div class="oped-related-thumb"></div>
                                    <div class="oped-related-info">
                                        <span class="oped-related-title">More coming soon</span>
                                    </div>
                                </a>
                            <?php endif; ?>
                        </div>
                    </div>

                </aside>
            </div>
        </div>
    </section>

    <!-- Related Content Engine (Read Next) -->
    <section class="related-content-engine" style="padding: 60px 0; background: #f8fafc; border-top: 1px solid #e2e8f0;">
        <div class="container">
            <h3 style="margin-bottom: 30px; font-weight: 700; color: #0f172a; font-size: 24px;">Read Next</h3>
            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(300px, 1fr)); gap: 30px;">
                <?php
                $related_query = new WP_Query( array(
                    'post_type' => $post_type,
                    'posts_per_page' => 3,
                    'post__not_in' => array( get_the_ID() ),
                    'orderby' => 'rand',
                ) );
                
                if ( $related_query->have_posts() ) :
                    while ( $related_query->have_posts() ) : $related_query->the_post();
                        $thumb = get_the_post_thumbnail_url(get_the_ID(), 'medium');
                ?>
                    <a href="<?php the_permalink(); ?>" class="oped-readnext-item" data-vhh-post-id="<?php echo (int) get_the_ID(); ?>" style="text-decoration: none; display: flex; flex-direction: column; background: white; border-radius: var(--radius-article, 0); overflow: hidden; box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.05); transition: transform 0.2s; border: 1px solid #e2e8f0;" onmouseover="this.style.transform='translateY(-5px)'" onmouseout="this.style.transform='translateY(0)'">
                        <div class="oped-readnext-thumb" style="position: relative; height: 200px; background-color: #cbd5e1; background-image: url('<?php echo $thumb; ?>'); background-size: cover; background-position: center;">
                            <?php echo vance_card_eyebrow_html( get_the_ID() ); ?>
                        </div>
                        <div style="padding: 24px; flex: 1; display: flex; flex-direction: column;">
                            <h4 style="font-size: 18px; font-weight: 700; color: #0f172a; margin-bottom: 12px; line-height: 1.4;"><?php the_title(); ?></h4>
                            <p style="font-size: 14px; color: #64748b; line-height: 1.6; margin-bottom: 12px; display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden;"><?php echo wp_trim_words( get_the_excerpt(), 18 ); ?></p>
                            <?php echo vance_card_meta_footer_html( get_the_ID() ); ?>
                        </div>
                    </a>
                <?php 
                    endwhile;
                    wp_reset_postdata();
                endif; 
                ?>
            </div>
        </div>
    </section>

    <!-- Post Navigation -->
    <section class="oped-navigation">
        <div class="container">
            <div class="oped-nav-wrapper">
                <?php
                $prev_post = get_previous_post( false, '', 'category' );
                $next_post = get_next_post( false, '', 'category' );
                ?>
                
                <?php if ( $prev_post ) : ?>
                    <a href="<?php echo get_permalink( $prev_post ); ?>" class="oped-nav-link oped-nav-prev">
                        <span class="oped-nav-label">
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                <line x1="19" y1="12" x2="5" y2="12"></line>
                                <polyline points="12 19 5 12 12 5"></polyline>
                            </svg>
                            Previous Article
                        </span>
                        <span class="oped-nav-title"><?php echo get_the_title( $prev_post ); ?></span>
                    </a>
                <?php else : ?>
                    <div></div>
                <?php endif; ?>
                
                <?php if ( $next_post ) : ?>
                    <a href="<?php echo get_permalink( $next_post ); ?>" class="oped-nav-link oped-nav-next">
                        <span class="oped-nav-label">
                            Next Article
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                <line x1="5" y1="12" x2="19" y2="12"></line>
                                <polyline points="12 5 19 12 12 19"></polyline>
                            </svg>
                        </span>
                        <span class="oped-nav-title"><?php echo get_the_title( $next_post ); ?></span>
                    </a>
                <?php endif; ?>
            </div>
        </div>
    </section>
    <!-- Premium Subscribe Section -->
    <section class="premium-subscribe-section">
        <div class="container">
            <div class="premium-subscribe">
                <h2>Join the Future of Health</h2>
                <p>Get the latest evidence-based research on gut health, longevity, and clinical nutrition delivered to your inbox weekly.</p>
                <div class="subscribe-form">
                    <input type="email" placeholder="Enter your email address...">
                    <button class="btn btn-primary">Join the Hub</button>
                </div>
                <div style="margin-top: 16px; font-size: 13px; color: #cbd5e1; opacity: 0.8;">
                    No spam. Just science. Unsubscribe any time.
                </div>
            </div>
        </div>
    </section>
</article>

<?php
endwhile;

get_footer();
?>
