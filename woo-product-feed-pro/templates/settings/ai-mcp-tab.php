<?php
/**
 * AI / MCP settings tab.
 *
 * @since 13.5.9
 *
 * @var array $panel Panel data from AI_MCP::get_panel_data().
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

$cta          = $panel['cta'];
$write_access = $panel['write_access'];
$endpoint     = $panel['endpoint'];
?>
<div class="adt-ai-mcp">
    <section class="adt-ai-mcp__hero">
        <div class="adt-ai-mcp__hero-main">
            <div class="adt-ai-mcp__eyebrow"><?php esc_html_e( 'WordPress Abilities API + Product Feed Pro', 'woo-product-feed-pro' ); ?></div>
            <h2 class="adt-ai-mcp__heading"><?php esc_html_e( 'Manage Your Product Feeds With Your Favorite AI', 'woo-product-feed-pro' ); ?></h2>
            <p class="adt-ai-mcp__intro">
                <?php
                printf(
                    /* translators: %s: StoreAgent plugin link. */
                    esc_html__( 'Connect your feeds to AI assistants like Claude, ChatGPT and Cursor. Ask them to launch a Google Shopping feed, find out why a product is missing, or tag every Meta feed for Black Friday, in plain English. Connect them with the free %s plugin.', 'woo-product-feed-pro' ),
                    '<a href="' . esc_url( $panel['wporg_url'] ) . '" target="_blank" rel="noopener noreferrer">StoreAgent</a>'
                );
                ?>
            </p>
            <div class="adt-ai-mcp__actions">
                <?php if ( 'link' === $cta['action'] ) : ?>
                    <a class="adt-ai-mcp__cta" href="<?php echo esc_url( $cta['url'] ); ?>">
                        <?php echo esc_html( $cta['label'] ); ?>
                        <span class="adt-tw-icon-[lucide--arrow-right]" aria-hidden="true"></span>
                    </a>
                <?php elseif ( 'none' !== $cta['action'] ) : ?>
                    <button type="button" class="adt-ai-mcp__cta adt-ai-mcp__install">
                        <?php echo esc_html( $cta['label'] ); ?>
                        <span class="adt-tw-icon-[lucide--arrow-right]" aria-hidden="true"></span>
                    </button>
                <?php endif; ?>

                <label class="adt-ai-mcp__toggle">
                    <input
                        type="checkbox"
                        role="switch"
                        class="adt-ai-mcp__toggle-input"
                        <?php checked( $write_access['enabled'] ); ?>
                        <?php disabled( ! $write_access['available'] ); ?>
                    />
                    <span class="adt-ai-mcp__toggle-track" aria-hidden="true"><span class="adt-ai-mcp__toggle-thumb"></span></span>
                    <span class="adt-ai-mcp__toggle-label"><?php esc_html_e( 'Allow AI to make changes', 'woo-product-feed-pro' ); ?></span>
                    <?php if ( ! $write_access['enabled'] && $write_access['allowed'] > 0 ) : ?>
                        <span class="adt-ai-mcp__toggle-count">
                            <?php
                            /* translators: 1: number of allowed write abilities, 2: total number of write abilities. */
                            echo esc_html( sprintf( _n( '%1$d / %2$d allowed', '%1$d / %2$d allowed', $write_access['total'], 'woo-product-feed-pro' ), $write_access['allowed'], $write_access['total'] ) );
                            ?>
                        </span>
                    <?php endif; ?>
                </label>
            </div>
            <p class="adt-ai-mcp__footnote" aria-live="polite"><?php echo esc_html( $write_access['note'] ? $write_access['note'] : $cta['note'] ); ?></p>
        </div>

        <div class="adt-ai-mcp__clients">
            <?php foreach ( $panel['clients'] as $client ) : ?>
                <div class="adt-ai-mcp__client">
                    <span class="adt-ai-mcp__client-logo<?php echo $client['dark'] ? ' adt-ai-mcp__client-logo--dark' : ''; ?>">
                        <img src="<?php echo esc_url( $client['image'] ); ?>" alt="" />
                    </span>
                    <span class="adt-ai-mcp__client-name"><?php echo esc_html( $client['name'] ); ?></span>
                </div>
            <?php endforeach; ?>
            <div class="adt-ai-mcp__client-more"><?php esc_html_e( '+ Any MCP Client', 'woo-product-feed-pro' ); ?></div>
        </div>
    </section>

    <section class="adt-ai-mcp__card">
        <div class="adt-ai-mcp__card-head">
            <h3 class="adt-ai-mcp__card-title"><?php esc_html_e( 'Try It: Feed Jobs AI Can Handle For You', 'woo-product-feed-pro' ); ?></h3>
            <a href="<?php echo esc_url( $panel['abilities_url'] ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Abilities API Docs →', 'woo-product-feed-pro' ); ?></a>
        </div>
        <p class="adt-ai-mcp__card-desc"><?php esc_html_e( 'Copy a prompt into your AI assistant. Anything that needs Elite or an admin account is marked.', 'woo-product-feed-pro' ); ?></p>

        <div class="adt-ai-mcp__filters" role="group" aria-label="<?php esc_attr_e( 'Filter prompts', 'woo-product-feed-pro' ); ?>">
            <button type="button" class="adt-ai-mcp__filter" data-category="" aria-pressed="true"><?php esc_html_e( 'All', 'woo-product-feed-pro' ); ?></button>
            <?php foreach ( $panel['categories'] as $category_key => $category_label ) : ?>
                <button type="button" class="adt-ai-mcp__filter" data-category="<?php echo esc_attr( $category_key ); ?>" aria-pressed="false"><?php echo esc_html( $category_label ); ?></button>
            <?php endforeach; ?>
        </div>

        <div class="adt-ai-mcp__recipes">
            <?php foreach ( $panel['recipes'] as $recipe ) : ?>
                <div class="adt-ai-mcp__recipe" data-category="<?php echo esc_attr( $recipe['category'] ); ?>">
                    <div class="adt-ai-mcp__recipe-head">
                        <span class="adt-ai-mcp__recipe-title">
                            <span class="<?php echo esc_attr( $recipe['icon'] ); ?>" aria-hidden="true"></span>
                            <?php echo esc_html( $recipe['title'] ); ?>
                        </span>
                        <?php if ( $recipe['needs'] ) : ?>
                            <span class="adt-ai-mcp__lock">
                                <span class="adt-tw-icon-[lucide--lock]" aria-hidden="true"></span>
                                <?php echo esc_html( $recipe['needs'] ); ?>
                            </span>
                        <?php endif; ?>
                    </div>
                    <div class="adt-ai-mcp__prompt">“<?php echo esc_html( $recipe['prompt'] ); ?>”</div>
                    <div class="adt-ai-mcp__steps">
                        <?php foreach ( $recipe['steps'] as $step ) : ?>
                            <code><?php echo esc_html( $step ); ?></code>
                        <?php endforeach; ?>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    </section>

    <section class="adt-ai-mcp__card adt-ai-mcp__endpoint">
        <div class="adt-ai-mcp__endpoint-main">
            <h3 class="adt-ai-mcp__card-title"><?php esc_html_e( 'Your Store\'s MCP Endpoint', 'woo-product-feed-pro' ); ?></h3>
            <p class="adt-ai-mcp__card-desc" aria-live="polite"><?php echo esc_html( $endpoint['help'] ); ?></p>
            <div class="adt-ai-mcp__endpoint-row">
                <code class="adt-ai-mcp__endpoint-url<?php echo $endpoint['available'] ? '' : ' adt-ai-mcp__endpoint-url--muted'; ?>"><?php echo esc_html( $endpoint['url'] ); ?></code>
                <button type="button" class="adt-ai-mcp__copy" data-url="<?php echo esc_attr( $endpoint['url'] ); ?>" <?php disabled( ! $endpoint['available'] ); ?>>
                    <span class="adt-tw-icon-[lucide--copy]" aria-hidden="true"></span>
                    <?php esc_html_e( 'Copy', 'woo-product-feed-pro' ); ?>
                </button>
            </div>
        </div>
        <div class="adt-ai-mcp__who">
            <div class="adt-ai-mcp__who-title"><?php esc_html_e( 'Who can use it', 'woo-product-feed-pro' ); ?></div>
            <div class="adt-ai-mcp__who-item">
                <span class="adt-tw-icon-[lucide--user-check]" aria-hidden="true"></span>
                <span>
                    <?php
                    printf(
                        /* translators: %s: the Shop Manager role name. */
                        esc_html__( 'Feed abilities need the %s role or higher.', 'woo-product-feed-pro' ),
                        '<strong>' . esc_html__( 'Shop Manager', 'woo-product-feed-pro' ) . '</strong>'
                    );
                    ?>
                </span>
            </div>
            <div class="adt-ai-mcp__who-item">
                <span class="adt-tw-icon-[lucide--shield]" aria-hidden="true"></span>
                <span>
                    <?php
                    printf(
                        /* translators: %s: the Administrator role name. */
                        esc_html__( 'Changing the Facebook Pixel or Google Ads tag needs an %s.', 'woo-product-feed-pro' ),
                        '<strong>' . esc_html__( 'Administrator', 'woo-product-feed-pro' ) . '</strong>'
                    );
                    ?>
                </span>
            </div>
        </div>
    </section>
</div>
