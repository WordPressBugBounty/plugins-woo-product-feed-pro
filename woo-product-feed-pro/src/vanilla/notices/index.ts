declare var $: any;

import './style.scss';
import { NotificationDrawer } from './drawer';
import { NotificationHeaderIcon } from './header-icon';

/**
 * Unified Notice System
 * Handles both traditional admin notices and notification drawer
 * All actions are data-driven from PHP - no hardcoded classes needed
 */
(function (w, d, $) {
  const { __ } = w.wp.i18n;

  // Traditional admin notices
  let $adminNotices = $('.adt-pfp-admin-notice');
  let currentNoticeIndex = 0;

  // A little longer than the 200 ms fade, so the fade callback runs first when it can.
  const CORE_REMOVE_DELAY = 250;

  /**
   * Generic action handler - works for ANY button with data attributes
   * Supports both traditional notices and drawer items
   */
  const handleAction = function (this: HTMLElement, e: any) {
    const $button = $(this);
    const $container = $button.closest('.adt-pfp-admin-notice, .adt-notification-drawer__item');

    if ($container.length === 0) return;

    const isDrawerItem = $container.hasClass('adt-notification-drawer__item');

    // Check if button has a link
    const href = $button.attr('href');
    const hasLink = href && href !== '#';
    const isExternal = $button.attr('target') === '_blank';

    const noticeType = $container.data('notice-type');

    // Check if it's a dismiss/response action first, before notice-type handlers,
    // so that the dismiss X button works on all notice types (including addon_install).
    if ($button.data('response') || $button.hasClass('notice-dismiss')) {
      // If it's an external link, let the browser handle it naturally (don't preventDefault)
      // This avoids popup blockers and ensures the link opens
      if (hasLink && isExternal) {
        // Let the link open naturally, dismiss in background
        handleDismiss($button, $container, isDrawerItem);
        return;
      }

      // For non-external links or links without href, prevent default and handle dismiss
      e.preventDefault();
      handleDismiss($button, $container, isDrawerItem);
      return;
    }

    // Check if it's an addon installation action (handled by external plugins via custom event).
    if (noticeType === 'addon_install') {
      e.preventDefault();
      const addonEvent: any = $.Event('adt:addon-install');
      addonEvent.addonData = {
        softwareKey: $button.data('addon_software_key'),
        nonce: $button.data('nonce'),
        button: $button,
        container: $container,
        isDrawerItem,
      };
      $(document).trigger(addonEvent);
      return;
    }

    // Check if it's a plugin installation action
    if (noticeType === 'plugin_recommendation') {
      e.preventDefault();
      handlePluginInstall($button, $container, isDrawerItem);
      return;
    }

    // Default: if it's just a link with no special data, let it work naturally
    if (!hasLink || href === '#') {
      e.preventDefault();
    }
  };

  /**
   * Handle plugin installation
   */
  const handlePluginInstall = ($button: any, $container: any, isDrawerItem: boolean) => {
    const pluginSlug = $button.data('plugin_slug');
    const nonce = $button.data('nonce');
    const noticeId = $container.attr('id') || $container.data('notice-id');
    const containerNonce = $container.data('nonce');

    if (!pluginSlug || !nonce) return;

    const originalText = $button.text();

    // Show loading state
    $button.text(__('Installing...', 'woo-product-feed-pro')).prop('disabled', true).addClass('disabled');

    // Install plugin via AJAX
    $.ajax({
      url: w.ajaxurl,
      type: 'POST',
      data: {
        action: 'adt_install_activate_plugin',
        plugin_slug: pluginSlug,
        silent: true,
        nonce: nonce,
      },
      success: (response: any) => {
        if (response.success) {
          $button.text(__('Installed', 'woo-product-feed-pro'));

          // Dismiss the notice
          if (noticeId && containerNonce) {
            $.post(w.ajaxurl, {
              action: 'adt_pfp_dismiss_admin_notice',
              notice_id: noticeId,
              nonce: containerNonce,
              response: 'installed',
            });
          }

          // Remove from UI
          removeNotification($container, isDrawerItem);
        } else {
          $button.text(originalText).prop('disabled', false).removeClass('disabled');
        }
      },
      error: () => {
        $button.text(originalText).prop('disabled', false).removeClass('disabled');
      },
    });
  };

  /**
   * Handle dismiss/snooze/response actions
   */
  const handleDismiss = ($button: any, $container: any, isDrawerItem: boolean) => {
    const response = $button.data('response') || 'dismissed';
    const noticeId = $container.attr('id') || $container.data('notice-id');
    const nonce = $container.data('nonce');

    // A notice with no nonce is not stored as dismissed. WordPress core removes it when its X is clicked,
    // so only show the next notice after the core fade (100 ms + 100 ms).
    if (!noticeId || !nonce) {
      if (!isDrawerItem && $button.hasClass('notice-dismiss')) {
        setTimeout(() => showNextNotice($container), CORE_REMOVE_DELAY);
      }
      return;
    }

    // Handle loading state if specified
    const withLoading = $button.hasClass('with-loading');
    const loadingText = $button.data('loading-text');
    if (withLoading && loadingText) {
      $container.empty().append($('<p>').text(loadingText));
    } else {
      $container.fadeOut('fast');
    }

    // Send AJAX request
    $.post(
      w.ajaxurl,
      {
        action: 'adt_pfp_dismiss_admin_notice',
        notice_id: noticeId,
        response: response,
        nonce: nonce,
      },
      (ajaxResponse: any) => {
        if (ajaxResponse.success && ajaxResponse.redirect) {
          window.location.href = ajaxResponse.redirect;
        } else {
          removeNotification($container, isDrawerItem);
        }
      }
    );
  };

  /**
   * Remove notification from UI
   */
  const removeNotification = ($container: any, isDrawerItem: boolean) => {
    // Show the next notice after the fade, so the two notices do not fade at the same time.
    let nextShown = false;
    const showNextOnce = () => {
      if (isDrawerItem || nextShown) return;
      nextShown = true;
      showNextNotice($container);
    };

    $container.fadeOut(200, () => {
      $container.remove();

      if (isDrawerItem) {
        updateDrawerState();
      }
      showNextOnce();
    });

    // WordPress core can remove a dismissed notice before the fade ends, and the fade callback then does not run.
    setTimeout(showNextOnce, CORE_REMOVE_DELAY);
  };

  /**
   * Show the next admin notice when a notice is removed.
   * Only one notice shows at a time, so without this the others stay hidden until a reload.
   */
  const showNextNotice = ($removed: any) => {
    $adminNotices = $('.adt-pfp-admin-notice').not($removed);

    if ($adminNotices.length === 0) return;

    currentNoticeIndex = currentNoticeIndex % $adminNotices.length;
    syncNavigationArrows();
    $adminNotices.eq(currentNoticeIndex).fadeIn(200);
  };

  /**
   * Update drawer badge count and check if empty
   */
  const updateDrawerState = () => {
    const drawer = (window as any).adtNotificationDrawer;
    if (drawer && typeof drawer.updateBadgeCount === 'function') {
      drawer.updateBadgeCount();
      drawer.checkIfEmpty();
    }
  };

  /**
   * Bind generic event handlers
   * Works for ANY button/link inside notice-actions or drawer actions
   */
  const bindEvents = () => {
    // Traditional notices - bind to any button/link in actions
    $(document).on(
      'click',
      '.adt-pfp-admin-notice button, .adt-pfp-admin-notice a, .adt-pfp-admin-notice .notice-dismiss',
      handleAction
    );

    // Drawer items - bind to any button/link in actions
    $(document).on('click', '.adt-notification-drawer__item a, .adt-notification-drawer__item button', handleAction);
  };

  /**
   * Give each notice the navigation arrows when more than one notice shows, else remove them.
   * Notices from different sources do not know about each other, so PHP cannot always add the arrows.
   * Keep this markup the same as the navigation markup in templates/notices/admin-notice.php.
   */
  const syncNavigationArrows = () => {
    if ($adminNotices.length < 2) {
      $adminNotices.find('.adt-notice-navigation').remove();
      return;
    }

    $adminNotices.each(function (this: HTMLElement) {
      const $notice = $(this);

      if ($notice.children('.adt-notice-navigation').length > 0) return;

      const $prev = $('<button type="button" class="adt-notice-nav-prev"></button>')
        .attr('aria-label', __('Previous notification', 'woo-product-feed-pro'))
        .append('<span class="dashicons dashicons-arrow-left-alt2"></span>');
      const $next = $('<button type="button" class="adt-notice-nav-next"></button>')
        .attr('aria-label', __('Next notification', 'woo-product-feed-pro'))
        .append('<span class="dashicons dashicons-arrow-right-alt2"></span>');

      $notice.prepend($('<div class="adt-notice-navigation"></div>').append($prev, $next));
    });
  };

  /**
   * Show one notice at a time, with arrows to move between them.
   */
  const addNavigationArrows = () => {
    syncNavigationArrows();

    if ($adminNotices.length > 1) {
      $adminNotices.hide();
      $adminNotices.eq(currentNoticeIndex).show();
    }

    const moveTo = (step: number) => {
      $adminNotices.eq(currentNoticeIndex).fadeOut(200, () => {
        currentNoticeIndex = (currentNoticeIndex + step + $adminNotices.length) % $adminNotices.length;
        $adminNotices.eq(currentNoticeIndex).fadeIn(200);
      });
    };

    $(document).on('click', '.adt-pfp-admin-notice .adt-notice-nav-prev', (e: Event) => {
      e.preventDefault();
      moveTo(-1);
    });

    $(document).on('click', '.adt-pfp-admin-notice .adt-notice-nav-next', (e: Event) => {
      e.preventDefault();
      moveTo(1);
    });
  };

  // Initialize
  $(document).ready(() => {
    // Initialize the notification drawer if element exists
    if ($('#adt-notification-drawer').length > 0) {
      const drawer = new NotificationDrawer();
      const headerIcon = new NotificationHeaderIcon(drawer);

      // Expose to window for external access if needed
      (window as any).adtNotificationDrawer = drawer;
      (window as any).adtNotificationHeaderIcon = headerIcon;
    }

    // Expose utilities for external plugins (e.g., Elite addon notices).
    (window as any).adtNotificationUtils = {
      removeNotification,
      updateDrawerState,
    };

    bindEvents();
    addNavigationArrows();
  });
})(window, document, jQuery);
