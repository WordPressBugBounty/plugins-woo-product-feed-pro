import './style.scss';

/**
 * Dashboard 7 / 30 / 90 day toggle.
 *
 * The template renders every period's text in `data-adt-periods` and every
 * period's bar width in `data-adt-periods-width`, so switching the period only
 * swaps values that are already on the page.
 */
const parsePeriods = (value: string | undefined): Record<string, string> => {
  try {
    return JSON.parse(value || '{}');
  } catch (e) {
    return {};
  }
};

const setPeriod = (root: HTMLElement, period: string) => {
  root.querySelectorAll<HTMLButtonElement>('.adt-dashboard__range-button').forEach((button) => {
    button.setAttribute('aria-pressed', button.dataset.period === period ? 'true' : 'false');
  });

  root.querySelectorAll<HTMLElement>('[data-adt-periods]').forEach((el) => {
    const values = parsePeriods(el.dataset.adtPeriods);
    if (period in values) {
      el.textContent = values[period];
    }
  });

  root.querySelectorAll<HTMLElement>('[data-adt-periods-width]').forEach((el) => {
    const values = parsePeriods(el.dataset.adtPeriodsWidth);
    if (period in values) {
      el.style.width = values[period];
    }
  });
};

const init = () => {
  const root = document.querySelector<HTMLElement>('.adt-dashboard');
  if (!root) {
    return;
  }

  root.querySelectorAll<HTMLButtonElement>('.adt-dashboard__range-button').forEach((button) => {
    button.addEventListener('click', () => setPeriod(root, button.dataset.period || ''));
  });
};

if (document.readyState === 'loading') {
  document.addEventListener('DOMContentLoaded', init);
} else {
  init();
}
