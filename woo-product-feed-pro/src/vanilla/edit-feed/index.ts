// Declare jQuery variables
declare var jQuery: any;
declare var $: any;

import './style.scss';

(function (w, d, $) {
  const { __, _x, sprintf } = w.wp.i18n;

  // DOM ready
  $(function () {
    const feedId = w.adtObj.feed_id;
    let feedData = w.adtObj.feed_data;
    let feedStatus = feedData?.status || '';

    // Set when the refresh button started a run, so its outcome is reported once it finishes.
    let refreshStarted = false;

    // Status request counter, and the counter value when the refresh was accepted.
    let statusSeq = 0;
    let refreshSeq = -1;
    let heartbeatInterval: NodeJS.Timeout;
    let heartbeatDelay = 0;
    let statusInFlight = false;
    let progressHideTimeout: NodeJS.Timeout;
    let pendingProgressHide: (() => void) | null = null;

    // The processing label as rendered by the template, to restore it after the completed state.
    const processingText: string = $('.adt-edit-feed-progress__label').text().trim();

    // Last run time the page has seen, to spot a refresh that started and finished between two checks.
    let lastUpdated: string = $('.adt-edit-feed-progress').attr('data-last-updated') || '';

    // Function to get the current tab from URL or form
    const getCurrentTab = (): string => {
      const currentParams = new URLSearchParams(window.location.search);
      return currentParams.get('tab') || 'general';
    };

    // Function to show WordPress style admin notices
    const showAdminNotice = (
      message: string,
      type: 'error' | 'info' | 'warning' | 'success'
    ): void => {
      // Remove any existing notice with our specific class
      $('.woosea-admin-notice').remove();

      // Create a new notice with WordPress standard classes.
      // The message is wrapped in a span in a flex row, because without the wrapper
      // its text, its <br> separators and any <a> it holds each become a flex item
      // of their own, and the sentence breaks apart into a spaced row.
      const noticeClass = `notice notice-${type} is-dismissible woosea-admin-notice`;
      const noticeHtml = `
        <div class="${noticeClass}">
          <p style="display: flex; align-items: center; gap: 8px;"><span>${message}</span></p>
          <button type="button" class="notice-dismiss">
            <span class="screen-reader-text">${__('Dismiss this notice.', 'woo-product-feed-pro')}</span>
          </button>
        </div>
      `;

      // Insert the notice at the top of the form
      $('#adt-edit-feed .tab-content').prepend(noticeHtml);

      // Make the dismiss button work
      $('.woosea-admin-notice .notice-dismiss').on('click', function () {
        // @ts-ignore
        $(this)
          .closest('.woosea-admin-notice')
          .fadeOut(300, function () {
            // @ts-ignore
            $(this).remove();
          });
      });
    };

    // Function to check if we're on the create new feed page (no feed ID in URL)
    const isCreateNewFeedPage = (): boolean => {
      return !new URLSearchParams(window.location.search).has('id');
    };

    // Function to validate project name without showing notices
    const validateProjectName = (showNotices: boolean = false): boolean => {
      // Only validate if project name field exists (only on General tab)
      if (!$('#projectname').length) {
        return true; // Skip validation if field doesn't exist
      }

      const input = $('#projectname');
      const inputValue = input.val();
      // Handle potential undefined value
      const value = typeof inputValue === 'string' ? inputValue : '';
      const re = /^[a-zA-Z0-9-_.àèìòùÀÈÌÒÙáéíóúýÁÉÍÓÚÝâêîôûÂÊÎÔÛãñõÃÑÕäëïöüÿÄËÏÖÜŸçÇßØøÅåÆæœ ]*$/;
      const minLength = 3;
      const maxLength = 30;
      const is_projectname = re.test(value);

      // Check for allowed characters
      if (!is_projectname) {
        if (showNotices) {
          showAdminNotice(
            __(
              'Sorry, only letters, numbers, whitespaces, -, . and _ are allowed for the projectname',
              'woo-product-feed-pro'
            ),
            'error'
          );
        }
        return false;
      } else {
        // Check for length of projectname
        if (value.length < minLength) {
          if (showNotices) {
            showAdminNotice(
              sprintf(
                /* translators: %d: minimum length of project name */
                __('Sorry, your project name needs to be at least %d characters long.', 'woo-product-feed-pro'),
                minLength
              ),
              'error'
            );
          }
          return false;
        } else if (value.length > maxLength) {
          if (showNotices) {
            showAdminNotice(
              sprintf(
                /* translators: %d: maximum length of project name */
                __('Sorry, your project name cannot be over %d characters long.', 'woo-product-feed-pro'),
                maxLength
              ),
              'error'
            );
          }
          return false;
        } else {
          // Valid project name
          return true;
        }
      }
    };

    // Function to check if required fields are filled in for new feed creation
    const validateRequiredFields = (): boolean => {
      const currentTab = getCurrentTab();

      // Only perform this validation on the final tab for new feeds
      if (isCreateNewFeedPage() && currentTab === 'conversion_analytics') {
        // Get temporary feed data via AJAX
        let allFieldsValid = true;
        let errorMessages: string[] = [];

        // Make an AJAX call to check other required fields that might be stored in the temp data
        $.ajax({
          url: w.ajaxurl,
          type: 'POST',
          async: false, // Make this synchronous so we get the result immediately
          data: {
            action: 'check_temp_feed_required_fields',
            nonce: w.adtObj.adtNonce,
          },
          success: function (response: any) {
            if (response.success === false) {
              allFieldsValid = false;

              // Add server-side validation errors to our list
              if (response.data && response.data.errors && Array.isArray(response.data.errors)) {
                response.data.errors.forEach((error: string) => {
                  errorMessages.push(error);
                });
              }
            }
          },
          error: function () {
            allFieldsValid = false;
            errorMessages.push(__('Could not validate feed configuration. Please try again.', 'woo-product-feed-pro'));
          },
        });

        // Show error messages if validation failed
        if (!allFieldsValid) {
          showAdminNotice(errorMessages.join('<br>'), 'error');
        }

        return allFieldsValid;
      }

      // For other tabs or existing feeds, return true
      return true;
    };

    /**
     * Run heartbeat to check if the feed is processing.
     * @returns void
     */
    const heartbeat = () => {
      const delay = feedStatus === 'processing' ? (w.adtObj.feedPollingInterval ?? 5000) : 10000;

      if (heartbeatDelay === delay && heartbeatInterval) {
        return;
      }

      // Start heartbeat, or restart it when the polling rate changes.
      clearInterval(heartbeatInterval);
      heartbeatDelay = delay;
      heartbeatInterval = setInterval(() => {
        checkFeedStatus(feedId);
      }, delay);
    };

    /**
     * Check the status of the feed.
     * @returns void
     */
    const checkFeedStatus = (feedId: number) => {
      // One batch can outlast the poll interval, so never stack requests on the server.
      if (statusInFlight) {
        return;
      }
      statusInFlight = true;

      const feedIds = [feedId];
      const seq = ++statusSeq;

      $.ajax({
        url: w.ajaxurl,
        type: 'POST',
        data: {
          action: 'adt_get_feed_processing_status',
          nonce: w.adtObj.adtNonce,
          feed_ids: feedIds,
        },
        // A hung request must not stop all later polls.
        timeout: 30000,
      }).done((response: any) => {
        // Ignore a response that was sent before the refresh was accepted, it can report a stale status.
        if (seq <= refreshSeq) {
          return;
        }

        if (response.success) {
          // Find the data array in the response that has the same feed ID.
          const feedDataObj = Array.isArray(response.data)
            ? response.data.find((data: any) => String(data.feed_id) === String(feedId))
            : null;
          const prevStatus = feedStatus;
          feedStatus = feedDataObj?.status || '';

          // A short run, for example one started from Manage Feeds, can finish between two checks.
          // last_updated is formatted to the minute, so two runs finishing in the same minute look alike.
          // A feed that never ran has no previous last_updated, so its first finished run counts too.
          const newLastUpdated: string = feedDataObj?.last_updated || '';
          const finishedUnseen = feedStatus === 'ready' && !!newLastUpdated && newLastUpdated !== lastUpdated;
          lastUpdated = newLastUpdated || lastUpdated;

          updateFeedProgress(Number(feedDataObj?.proc_perc) || 0, finishedUnseen);
          heartbeat();
          updateContainerStatus();
          updateFormSubmitButton();
          $('.adt-edit-feed-action-refresh').prop('disabled', feedStatus === 'processing');

          // Enable View Feed when a run ends with a file, including runs started outside this page.
          // A steady `ready` does not prove the file exists, so only react to the end of a run.
          if (feedStatus === 'ready' && (refreshStarted || prevStatus === 'processing')) {
            // Point View Feed at the new file without reloading, so unsaved edits survive.
            const $view = $('.adt-edit-feed-action-view');
            $view.find('.adt-edit-feed-view-unavailable').remove();
            $view
              .removeClass('disabled')
              .removeAttr('aria-disabled title')
              .attr({ href: $view.data('href'), target: '_blank', rel: 'noopener' });
          }

          if (refreshStarted && feedStatus !== 'processing') {
            refreshStarted = false;

            if (feedStatus === 'stopped') {
              showAdminNotice(__('The feed refresh was cancelled.', 'woo-product-feed-pro'), 'warning');
            } else if (feedStatus !== 'ready') {
              showAdminNotice(
                __('The feed could not be generated. Check the WooCommerce logs, then try again.', 'woo-product-feed-pro'),
                'error'
              );
            }
          }
        }
      }).always(() => {
        statusInFlight = false;
      });
    };

    /**
     * Disable the form submit button.
     * @returns void
     */
    const updateFormSubmitButton = (): void => {
      const status = feedStatus === 'processing' ? 'disabled' : 'enabled';

      // Check if there is an input or button with type="submit".
      const $form = $('.adt-edit-feed-form');
      $form.find('button[type="submit"]').prop('disabled', status === 'disabled');
    };

    /**
     * Update the container status.
     * @returns void
     */
    const updateContainerStatus = (): void => {
      const $container = $('#adt-edit-feed');
      $container.attr('data-status', feedStatus);
    };

    /**
     * Hide the completed progress bar after a short delay. The delay only starts while the
     * tab is visible, so a result that arrives in a background tab is still there when the
     * person switches back to it.
     * @param $progress The progress bar element.
     * @returns void
     */
    const scheduleProgressHide = ($progress: any): void => {
      const start = () => {
        progressHideTimeout = setTimeout(() => {
          // A newer run may have taken over the bar in the meantime.
          if ($progress.hasClass('is-complete')) {
            $progress.prop('hidden', true).removeClass('is-complete');
          }
        }, 2000);
      };

      // Keep a single pending listener, so repeated completions in a hidden tab do not pile up.
      if (pendingProgressHide) {
        document.removeEventListener('visibilitychange', pendingProgressHide);
        pendingProgressHide = null;
      }

      if (!document.hidden) {
        start();
        return;
      }

      pendingProgressHide = start;
      document.addEventListener('visibilitychange', start, { once: true });
    };

    /**
     * Show the progress bar while the feed is processing. When a run that showed the bar
     * finishes, hold it at 100% with a success message, then hide it.
     * @param percent The processing percentage, from 0 to 100.
     * @param finishedUnseen True when a run finished since the last check without the bar showing it.
     * @returns void
     */
    const updateFeedProgress = (percent: number = 0, finishedUnseen: boolean = false): void => {
      const $progress = $('.adt-edit-feed-progress');
      const $label = $progress.find('.adt-edit-feed-progress__label');
      const wasShown = !$progress.prop('hidden') && !$progress.hasClass('is-complete');

      const render = (value: number) => {
        $progress.find('.adt-edit-feed-progress__fill').css('width', `${value}%`);
        $progress.find('.adt-edit-feed-progress__percent').text(`${value}%`);
        $progress.find('[role="progressbar"]').attr('aria-valuenow', value);
      };

      // Let the completed state run out its timer, later polls report ready again.
      if (feedStatus === 'ready' && $progress.hasClass('is-complete')) {
        return;
      }

      clearTimeout(progressHideTimeout);
      if (pendingProgressHide) {
        document.removeEventListener('visibilitychange', pendingProgressHide);
        pendingProgressHide = null;
      }

      if (feedStatus === 'processing') {
        $progress.removeClass('is-complete').prop('hidden', false);
        $label.text(processingText);
        render(Math.max(0, Math.min(100, Math.round(percent))));
        return;
      }

      if (feedStatus === 'ready' && (wasShown || finishedUnseen)) {
        $progress.addClass('is-complete').prop('hidden', false);
        $label.text(__('Feed refreshed successfully.', 'woo-product-feed-pro'));
        render(100);
        scheduleProgressHide($progress);
        return;
      }

      $progress.prop('hidden', true).removeClass('is-complete');
    };

    // Refresh Feed button.
    $('.adt-edit-feed-action-refresh').on('click', function (e: JQuery.ClickEvent) {
      e.preventDefault();
      const $button = $(e.currentTarget);

      if (!confirm(__('Are you sure you want to refresh this feed now?', 'woo-product-feed-pro'))) {
        return;
      }

      $button.prop('disabled', true);

      $.ajax({
        url: w.ajaxurl,
        type: 'POST',
        data: {
          action: 'adt_feed_action_refresh',
          id: feedId,
          nonce: w.adtObj.adtNonce,
        },
      })
        .done((response: any) => {
          // The endpoint answers success(false) when generation was refused,
          // for example because the feed is already processing.
          if (!response.success || response.data === false) {
            $button.prop('disabled', false);
            showAdminNotice(
              (typeof response.data === 'string' ? response.data : response.data?.message) ||
                __('The feed could not be refreshed. Check the WooCommerce logs, then try again.', 'woo-product-feed-pro'),
              'error'
            );
            return;
          }

          refreshSeq = statusSeq;
          refreshStarted = true;
          feedStatus = 'processing';
          updateFeedProgress();
          updateContainerStatus();
          updateFormSubmitButton();
        })
        .fail(() => {
          $button.prop('disabled', false);
          showAdminNotice(__('A network error occurred. Please try again.', 'woo-product-feed-pro'), 'error');
        });
    });

    /**
     * Check the status of the feed on load.
     * @returns void
     */
    const checkFeedStatusOnLoad = () => {
      if (!isCreateNewFeedPage()) {
        heartbeat();
        updateFormSubmitButton();
      }
    };

    // Check the status of the feed on load.
    checkFeedStatusOnLoad();

    // Background tabs throttle timers, so check right away when the person comes back.
    document.addEventListener('visibilitychange', () => {
      if (!document.hidden && !isCreateNewFeedPage()) {
        checkFeedStatus(feedId);
      }
    });

    // Handle form submission
    // @ts-ignore
    $('.adt-edit-feed-form').on('submit', function (e) {
      const currentTab = getCurrentTab();

      // Validate based on current tab
      if (currentTab === 'general') {
        // On General tab, validate project name
        const isValid = validateProjectName(true);
        if (!isValid) {
          e.preventDefault();
          return false;
        }
      } else if (currentTab === 'conversion_analytics' && isCreateNewFeedPage()) {
        // On final tab for new feeds, validate all required fields
        if (!validateRequiredFields()) {
          e.preventDefault();
          // Scroll to the top to show the error message
          window.scrollTo(0, 0);
          return false;
        }
      }

      // Check rule value if it exists (for filters & rules tab)
      if ($('#rulevalue').length) {
        const ruleValue = $('#rulevalue').val();
        const value = typeof ruleValue === 'string' ? ruleValue : '';
        const minLength = 1;
        const maxLength = 200;

        if (value.length < minLength) {
          showAdminNotice(__('Sorry, rule value minimum length is 1 character', 'woo-product-feed-pro'), 'error');
          e.preventDefault();
          return false;
        } else if (value.length > maxLength) {
          showAdminNotice(
            sprintf(
              /* translators: %d: maximum length of rule value */
              __('Sorry, rule value cannot be over %d characters long.', 'woo-product-feed-pro'),
              maxLength
            ),
            'error'
          );
          e.preventDefault();
          return false;
        }
      }

      // Let form submit normally if validation passes
      return true;
    });

    // Function to check if the target URL is navigating to another tab within the same edit feed page
    const isNavigatingToSameEditPage = (targetUrl: string): boolean => {
      // If there's no URL, we can't determine, so return false
      if (!targetUrl) return false;

      // If it's not an HTTP URL (e.g., javascript:void(0)), it's not navigating away
      if (!targetUrl.startsWith('http')) return false;

      try {
        const currentUrl = new URL(window.location.href);
        const destination = new URL(targetUrl);

        // Check if we're staying on the edit feed page
        const currentPageParam = currentUrl.searchParams.get('page');
        const destPageParam = destination.searchParams.get('page');

        // If we're navigating to the same edit feed page, don't show warning
        return destPageParam === 'adt-edit-feed';
      } catch (e) {
        // If parsing fails, assume we're navigating away
        return false;
      }
    };

    // Variable to track if we're submitting the form
    let isSubmittingForm = false;

    // Only add the beforeunload handler if we're on the create new feed page
    if (isCreateNewFeedPage()) {
      // Track when the form is being submitted to avoid showing the warning
      $('.adt-edit-feed-form').on('submit', function () {
        isSubmittingForm = true;
      });

      // Track clicks on tab navigation links to avoid showing warnings.
      // A notice can also link to another tab of this page, and a notice is
      // added after this handler is bound, so the handler is delegated.
      $(d).on('click', '.woo-product-feed-pro-nav-tab-wrapper .nav-tab, .woosea-admin-notice a[href]', function () {
        // @ts-ignore
        // The link is within the edit feed page tabs, so temporarily disable the warning
        const linkHref = $(this).attr('href');
        if (linkHref && isNavigatingToSameEditPage(linkHref)) {
          // Create a flag to bypass the warning
          isSubmittingForm = true;
          // Reset the flag after the page load happens
          setTimeout(() => {
            isSubmittingForm = false;
          }, 100);
        }
      });

      // Add the beforeunload event handler
      // @ts-ignore
      $(window).on('beforeunload', function (e) {
        // Don't show warning if the form is being submitted or navigating to same page
        if (!isSubmittingForm) {
          // The returned string is ignored in modern browsers
          // They show a standard message instead
          const confirmationMessage = __(
            'Leaving this page will result in losing your feed configuration. Are you sure you want to leave?',
            'woo-product-feed-pro'
          );

          // For older browsers that support returnValue
          // Use type assertion to avoid TypeScript errors
          (e as any).returnValue = confirmationMessage;
          return confirmationMessage;
        }
      });
    }

    // Turn on UTM tracking from the notice on the Conversion & Google Analytics tab.
    $('.adt-enable-utm-tracking').on('click', function (this: HTMLElement) {
      const $button = $(this);
      $button.prop('disabled', true);

      $.ajax({
        url: w.ajaxurl,
        type: 'POST',
        data: {
          action: 'adt_feed_action_enable_utm',
          nonce: w.adtObj.adtNonce,
          id: $button.data('feed-id'),
        },
      })
        .done((response: any) => {
          if (response.success) {
            $('.adt-utm-tracking-off-notice, .adt-feed-attribution-reason[data-reason="utm-disabled"]').remove();
            $('#googleanalytics input[name="utm_on"]').prop('checked', true);
            showAdminNotice(response.data.message, 'success');
          } else {
            showAdminNotice(response.data?.message || __('Could not turn on UTM tracking.', 'woo-product-feed-pro'), 'error');
            $button.prop('disabled', false);
          }
        })
        .fail(() => {
          showAdminNotice(__('Could not turn on UTM tracking.', 'woo-product-feed-pro'), 'error');
          $button.prop('disabled', false);
        });
    });
  });
})(window, document, jQuery);
