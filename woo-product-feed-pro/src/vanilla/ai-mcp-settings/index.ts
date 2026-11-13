declare var jQuery: any;

import './style.scss';

/**
 * AI / MCP settings tab behaviour.
 *
 * Handles: StoreAgent install / activate (reusing the existing `adt_install_activate_plugin` AJAX),
 * the "Allow AI to make changes" toggle, the prompt category filter and the endpoint copy button.
 */
(function (w: any, d: Document, $: any) {
  const { __ } = w.wp.i18n;
  const cfg = w.adtAiMcp || {};

  $(function () {
    const $panel = $('.adt-ai-mcp');
    const $footnote = $panel.find('.adt-ai-mcp__footnote');

    // Install or activate StoreAgent in place, then reload on the same tab.
    $panel.on('click', '.adt-ai-mcp__install', function (this: HTMLButtonElement) {
      const $button = $(this);

      $button.prop('disabled', true);
      $footnote.text(__('Setting up StoreAgent…', 'woo-product-feed-pro'));

      $.ajax({
        url: w.ajaxurl,
        type: 'POST',
        data: { action: 'adt_install_activate_plugin', plugin_slug: cfg.pluginSlug, silent: true, nonce: cfg.installNonce },
      }).then(
        (response: any) => {
          if (response && response.success) {
            $footnote.text(__('StoreAgent is active. Reloading the page…', 'woo-product-feed-pro'));
            w.location.reload();
            return;
          }
          $footnote.text(String((response && response.data) || __('StoreAgent could not be set up. Please try again.', 'woo-product-feed-pro')));
          $button.prop('disabled', false);
        },
        (xhr: any) => {
          // check_ajax_referer() answers 403 when the nonce has expired, so a retry cannot work until the page reloads.
          $footnote.text(
            xhr && 403 === xhr.status
              ? __('Your session expired. Reload the page and try again.', 'woo-product-feed-pro')
              : __('A network error occurred. Please try again.', 'woo-product-feed-pro')
          );
          $button.prop('disabled', false);
        }
      );
    });

    // Allow or block every AdTribes write ability in the StoreAgent MCP allowlist.
    $panel.on('change', '.adt-ai-mcp__toggle-input', function (this: HTMLInputElement) {
      const input = this;
      const enabled = input.checked;

      input.disabled = true;

      w.wp
        .apiFetch({ path: cfg.writePath, method: 'POST', data: { enabled } })
        .then((response: any) => {
          $panel.find('.adt-ai-mcp__toggle-count').remove();
          $footnote.text(response.message);
        })
        .catch((error: any) => {
          input.checked = !enabled;
          $footnote.text((error && error.message) || __('The AI write access could not be changed. Please try again.', 'woo-product-feed-pro'));
        })
        .finally(() => {
          input.disabled = false;
        });
    });

    // Show only the prompt cards in the picked category.
    $panel.on('click', '.adt-ai-mcp__filter', function (this: HTMLButtonElement) {
      const category = $(this).data('category');

      $panel.find('.adt-ai-mcp__filter').attr('aria-pressed', 'false');
      $(this).attr('aria-pressed', 'true');
      $panel.find('.adt-ai-mcp__recipe').each(function (this: HTMLElement) {
        $(this).prop('hidden', !!category && $(this).data('category') !== category);
      });
    });

    // Copy the MCP endpoint URL.
    $panel.on('click', '.adt-ai-mcp__copy', function (this: HTMLButtonElement) {
      const $button = $(this);
      const $help = $panel.find('.adt-ai-mcp__endpoint .adt-ai-mcp__card-desc');

      const done = () => $help.text(__('The MCP endpoint URL is on your clipboard.', 'woo-product-feed-pro'));

      // Select the URL text and use the legacy copy command. When that fails too, the URL stays selected, so the user
      // only has to press Cmd/Ctrl+C.
      const legacyCopy = () => {
        const range = d.createRange();
        const selection = w.getSelection();

        range.selectNodeContents($panel.find('.adt-ai-mcp__endpoint-url').get(0));
        selection.removeAllRanges();
        selection.addRange(range);

        if (d.execCommand('copy')) {
          done();
        } else {
          $help.text(__('Could not copy the URL. It is selected, so press Cmd/Ctrl+C to copy it.', 'woo-product-feed-pro'));
        }
      };

      // navigator.clipboard is undefined when wp-admin loads over plain HTTP.
      if (!navigator.clipboard) {
        legacyCopy();
        return;
      }

      navigator.clipboard.writeText(String($button.data('url'))).then(done, legacyCopy);
    });
  });
})(window, document, jQuery);
