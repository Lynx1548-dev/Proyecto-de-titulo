import React, { act } from 'react';
import { createRoot } from 'react-dom/client';
import { describe, expect, test, vi } from 'vitest';
import { router } from '@inertiajs/react';
import { renderToStaticMarkup } from 'react-dom/server';
import FilterCard from '../../resources/js/Components/FilterCard.jsx';
import PeriodSearch from '../../resources/js/Components/PeriodSearch.jsx';

globalThis.IS_REACT_ACT_ENVIRONMENT = true;

function timeOptions(filters, field = 'return-time') {
  const html = renderToStaticMarkup(React.createElement(PeriodSearch, {
    filters: {
      pickup_location: 'Limache', start_date: '2026-10-02', end_date: '2026-10-02',
      start_time: '13:00', end_time: '', transmission: '', category: '', min_price: '', max_price: '',
      ...filters,
    },
    options: { transmissions: [], categories: [] },
    today: '2026-10-01',
  }));

  return html.match(new RegExp(`<select id="${field}".*?</select>`))[0];
}

function renderCard(filters, props = {}, component = PeriodSearch) {
  const container = document.createElement('div');
  document.body.append(container);
  const root = createRoot(container);
  act(() => root.render(React.createElement(component, {
    filters: {
      pickup_location: 'Limache', start_date: '2026-10-02', end_date: '2026-10-02',
      start_time: '13:00', end_time: '13:30', transmission: '', category: '', min_price: '', max_price: '',
      ...filters,
    },
    options: { transmissions: [], categories: [] },
    today: '2026-10-01',
    ...props,
  })));

  return { container, root };
}

describe('PeriodSearch and FilterCard', () => {
  test('starts at the earliest pickup date and disables pickup times that already passed today', () => {
    const { container, root } = renderCard({ start_time: '' }, { today: '2026-10-02', earliestPickup: '2026-10-02', businessTime: '13:00' });

    expect(container.querySelector('#pickup-date').min).toBe('2026-10-02');
    expect(container.querySelector('#pickup-time option[value="13:00"]').disabled).toBe(true);
    expect(container.querySelector('#pickup-time option[value="13:30"]').disabled).toBe(false);
    act(() => root.unmount());
    container.remove();
  });

  test('same-day return disables times up to and including pickup', () => {
    const options = timeOptions({});

    expect(options).toMatch(/<option value="12:30" disabled="">/);
    expect(options).toMatch(/<option value="13:00" disabled="">/);
    expect(options).toMatch(/<option value="13:30">/);
  });

  test('a later return date does not disable earlier times', () => {
    const options = timeOptions({ end_date: '2026-10-03' });

    expect(options).toMatch(/<option value="12:30">/);
    expect(options).toMatch(/<option value="13:00">/);
  });

  test('return times remain available until pickup time is selected', () => {
    const options = timeOptions({ start_time: '' });

    expect(options).toMatch(/<option value="12:30">/);
  });

  test('weekdays offer 09:00 to 18:00 for pickup and return', () => {
    for (const field of ['pickup-time', 'return-time']) {
      const options = timeOptions({ start_time: '' }, field);
      expect(options).toMatch(/value="09:00"/);
      expect(options).toMatch(/value="18:00"/);
      expect(options).not.toMatch(/value="08:30"|value="18:30"/);
    }
  });

  test('saturday offers times only until 14:00', () => {
    for (const field of ['pickup-time', 'return-time']) {
      const options = timeOptions({ start_date: '2026-10-03', end_date: '2026-10-03', start_time: '' }, field);
      expect(options).toMatch(/value="14:00"/);
      expect(options).not.toMatch(/value="14:30"/);
    }
  });

  test('sunday allows return times from 08:00 to 21:00 but no pickup', () => {
    const dates = { start_date: '2026-10-04', end_date: '2026-10-04', start_time: '' };
    const pickup = timeOptions(dates, 'pickup-time');
    const returning = timeOptions(dates);

    expect(pickup).not.toMatch(/value="09:00"/);
    expect(returning).toMatch(/value="08:00"/);
    expect(returning).toMatch(/value="08:30"/);
    expect(returning).toMatch(/value="21:00"/);
    expect(returning).not.toMatch(/value="07:30"/);
  });

  test('changing pickup date resets invalid times and advances an earlier return date', () => {
    const { container, root } = renderCard({ start_time: '10:00', end_time: '10:30' });
    const pickupDate = container.querySelector('#pickup-date');

    act(() => {
      Object.getOwnPropertyDescriptor(window.HTMLInputElement.prototype, 'value').set.call(pickupDate, '2026-10-04');
      pickupDate.dispatchEvent(new window.Event('change', { bubbles: true }));
    });

    expect(container.querySelector('#pickup-date').value).toBe('2026-10-04');
    expect(container.querySelector('#return-date').value).toBe('2026-10-04');
    expect(container.querySelector('#pickup-time').value).toBe('');
    act(() => root.unmount());
    container.remove();
  });

  test('changing pickup time clears an earlier return time on the same day', () => {
    const { container, root } = renderCard({ start_time: '13:00', end_time: '13:30' });
    const pickupTime = container.querySelector('#pickup-time');

    act(() => {
      pickupTime.value = '14:00';
      pickupTime.dispatchEvent(new Event('change', { bubbles: true }));
    });

    expect(container.querySelector('#pickup-time').value).toBe('14:00');
    expect(container.querySelector('#return-time').value).toBe('');
    act(() => root.unmount());
    container.remove();
  });

  test('shows errors from the redirect of a directly opened URL', () => {
    const { container, root } = renderCard({}, { initialErrors: { category: 'Este campo contiene caracteres no válidos.' } }, FilterCard);

    const category = container.querySelector('#category');
    expect(category.getAttribute('aria-invalid')).toBe('true');
    const message = container.querySelector(`#${category.getAttribute('aria-describedby')}`);
    expect(message.textContent).toBe('Este campo contiene caracteres no válidos.');
    expect(message.getAttribute('role')).toBe('alert');
    expect(container.querySelector('#transmission').hasAttribute('aria-describedby')).toBe(false);
    act(() => root.unmount());
    container.remove();
  });

  test('a sunday pickup announces the notice, links it to the pickup time and drops the corrected error', () => {
    const { container, root } = renderCard({}, { initialErrors: { start_time: 'La hora de retiro no es válida.' } });
    const pickupDate = container.querySelector('#pickup-date');

    act(() => {
      Object.getOwnPropertyDescriptor(window.HTMLInputElement.prototype, 'value').set.call(pickupDate, '2026-10-04');
      pickupDate.dispatchEvent(new window.Event('change', { bubbles: true }));
    });

    const pickupTime = container.querySelector('#pickup-time');
    expect(pickupTime.getAttribute('aria-invalid')).toBe('false');
    expect(pickupTime.getAttribute('aria-describedby')).toBe('pickup-time-notice');
    expect(container.querySelector('#pickup-time-notice').getAttribute('role')).toBe('alert');
    expect(container.querySelector('#error-start_time')).toBeNull();
    act(() => root.unmount());
    container.remove();
  });

  test('search keeps form and scroll only while staying on the same page with results or errors', () => {
    const visit = vi.spyOn(router, 'get').mockImplementation(() => {});
    window.history.replaceState(null, '', '/vehiculos?start_date=2026-10-02');
    const { container, root } = renderCard({});

    act(() => container.querySelector('form').dispatchEvent(new Event('submit', { bubbles: true, cancelable: true })));
    expect(visit.mock.calls[0][0]).toBe('/vehiculos');
    const { preserveState, preserveScroll } = visit.mock.calls[0][2];
    const keeps = (props, url = '/vehiculos?start_date=2026-10-03') => {
      const page = { url, props: { hasSearched: false, errors: {}, ...props } };
      return [preserveState(page), preserveScroll(page)];
    };

    expect(keeps({ hasSearched: true })).toEqual([true, true]);
    expect(keeps({ errors: { max_price: 'Error' } })).toEqual([true, true]);
    expect(keeps({})).toEqual([false, false]);
    expect(keeps({ hasSearched: true }, '/')).toEqual([false, false]);
    visit.mockRestore();
    act(() => root.unmount());
    container.remove();
  });
});
