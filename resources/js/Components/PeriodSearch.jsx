import { useEffect } from 'react';
import { useForm } from '@inertiajs/react';

function timeOptionsFor(date, isPickup) {
  if (!date) return [];
  const day = new Date(`${date}T12:00:00Z`).getUTCDay();
  if (Number.isNaN(day) || (day === 0 && isPickup)) return [];
  const openingHour = day === 0 ? 8 : 9;
  const closingHour = day === 0 ? 21 : day === 6 ? 14 : 18;
  return Array.from({ length: (closingHour - openingHour) * 2 + 1 }, (_, index) => {
    const minutes = openingHour * 60 + index * 30;
    return `${String(Math.floor(minutes / 60)).padStart(2, '0')}:${String(minutes % 60).padStart(2, '0')}`;
  });
}

export const fieldClass = 'w-full min-h-11 rounded-lg border border-slate-500 bg-white px-3 py-2 text-slate-900 aria-[invalid=true]:border-red-700';

export function FieldError({ field, errors }) {
  return errors[field] ? <p id={`error-${field}`} role="alert" className="mt-1.5 text-sm font-medium text-red-700">{errors[field]}</p> : null;
}

/** Period search shared by Inicio and «Cambiar fechas»; submits the catalog GET with the applied filters. */
function PeriodSearch({ id, filters, today, earliestPickup = today, businessTime = '', initialErrors = {}, onSearched, onCancel }) {
  const { data, setData, get, transform, processing, errors, setError, clearErrors } = useForm(filters);
  // The server rejects a pickup that is not in the future, so today's past slots can't be chosen.
  const pickupHasPassed = (date, time) => date === today && time <= businessTime;
  // A directly opened URL that fails validation redirects here with errors useForm never received; later searches set their own.
  useEffect(() => {
    setError(initialErrors);
  }, []);
  const updatePeriod = (changes) => {
    const period = { ...data, ...changes };
    if (period.start_time && (pickupHasPassed(period.start_date, period.start_time) || !timeOptionsFor(period.start_date, true).includes(period.start_time))) period.start_time = '';
    if (period.end_time && !timeOptionsFor(period.end_date, false).includes(period.end_time)) period.end_time = '';
    if (period.start_date && period.start_date === period.end_date && period.start_time && period.end_time <= period.start_time) {
      period.end_time = '';
    }
    setData(period);
    clearErrors('start_date', 'end_date', 'start_time', 'end_time');
  };
  const changeStartDate = (event) => {
    const start = event.target.value;
    updatePeriod({ start_date: start, end_date: data.end_date < start ? start : data.end_date });
  };
  const search = (event) => {
    event.preventDefault();
    // Only a page that stays on screen keeps its state and scroll: errors on this form, or new results while editing a search.
    const fromPath = window.location.pathname;
    const staysOnPage = (page) => page.url.split('?')[0] === fromPath && (page.props.hasSearched || Object.keys(page.props.errors ?? {}).length > 0);
    // Filters come from the current results, which the filter bar may have changed since this form mounted.
    transform((form) => ({ ...filters, pickup_location: form.pickup_location, start_date: form.start_date, end_date: form.end_date, start_time: form.start_time, end_time: form.end_time }));
    get('/vehiculos', { preserveState: staysOnPage, preserveScroll: staysOnPage, onSuccess: onSearched });
  };
  // The native picker keeps focus on its input and returns it there when closed.
  const openDatePicker = (event) => {
    try {
      event.currentTarget.showPicker();
    } catch {
      // Browsers without showPicker keep their default date input behaviour.
    }
  };
  const openDatePickerFromKey = (event) => {
    if (event.key === 'Enter' || event.key === ' ') {
      event.preventDefault();
      openDatePicker(event);
    }
  };
  const datePickerProps = { onClick: openDatePicker, onKeyDown: openDatePickerFromKey, className: fieldClass };
  const describedBy = (...ids) => ids.filter(Boolean).join(' ') || undefined;
  const errorAttributes = (field, extra) => ({ 'aria-invalid': Boolean(errors[field]), 'aria-describedby': describedBy(extra, errors[field] && `error-${field}`) });
  const pickupTimes = timeOptionsFor(data.start_date, true);
  const returnTimes = timeOptionsFor(data.end_date, false);
  const isSundayPickup = Boolean(data.start_date) && pickupTimes.length === 0;
  const legendClass = 'mb-3 text-lg font-bold text-slate-900';

  return (
    <form id={id} onSubmit={search} className="rounded-2xl border border-slate-200 bg-white p-5 shadow-lg sm:p-6">
      <p className="mb-5 text-slate-700">
        Lugar de retiro y devolución: <strong className="text-slate-900">Limache</strong>
      </p>
      <FieldError field="pickup_location" errors={errors} />
      <div className="grid grid-cols-1 gap-6 md:grid-cols-2">
        <fieldset className="rounded-xl bg-blue-50 p-4">
          <legend className={`${legendClass} float-left w-full`}>Retiro</legend>
          <div className="clear-both grid grid-cols-1 gap-4 sm:grid-cols-2">
            <div>
              <label htmlFor="pickup-date" className="mb-1.5 block font-medium text-slate-800">Fecha de retiro</label>
              <input id="pickup-date" {...errorAttributes('start_date')} type="date" required value={data.start_date} min={earliestPickup} onChange={changeStartDate} {...datePickerProps} />
              <FieldError field="start_date" errors={errors} />
            </div>
            <div>
              <label htmlFor="pickup-time" className="mb-1.5 block font-medium text-slate-800">Hora de retiro</label>
              <select id="pickup-time" {...errorAttributes('start_time', isSundayPickup && 'pickup-time-notice')} required value={data.start_time || ''} onChange={(event) => updatePeriod({ start_time: event.target.value })} className={fieldClass}>
                <option value="">Selecciona una hora</option>
                {pickupTimes.map((time) => <option key={time} value={time} disabled={pickupHasPassed(data.start_date, time)}>{time}</option>)}
              </select>
              {isSundayPickup && <p id="pickup-time-notice" role="alert" className="mt-1.5 text-sm font-medium text-red-700">No se permiten retiros los domingos.</p>}
              <FieldError field="start_time" errors={errors} />
            </div>
          </div>
        </fieldset>
        <fieldset className="rounded-xl bg-blue-50 p-4">
          <legend className={`${legendClass} float-left w-full`}>Devolución</legend>
          <div className="clear-both grid grid-cols-1 gap-4 sm:grid-cols-2">
            <div>
              <label htmlFor="return-date" className="mb-1.5 block font-medium text-slate-800">Fecha de devolución</label>
              <input id="return-date" {...errorAttributes('end_date')} type="date" required value={data.end_date} min={data.start_date || earliestPickup} onChange={(event) => updatePeriod({ end_date: event.target.value })} {...datePickerProps} />
              <FieldError field="end_date" errors={errors} />
            </div>
            <div>
              <label htmlFor="return-time" className="mb-1.5 block font-medium text-slate-800">Hora de devolución</label>
              <select id="return-time" {...errorAttributes('end_time')} required value={data.end_time || ''} onChange={(event) => setData('end_time', event.target.value)} className={fieldClass}>
                <option value="">Selecciona una hora</option>
                {returnTimes.map((time) => <option key={time} value={time} disabled={Boolean(data.start_date && data.start_date === data.end_date && data.start_time && time <= data.start_time)}>{time}</option>)}
              </select>
              <FieldError field="end_time" errors={errors} />
            </div>
          </div>
        </fieldset>
      </div>
      <div className="mt-6 flex flex-col-reverse gap-3 sm:flex-row sm:justify-end">
        {onCancel && (
          <button type="button" onClick={onCancel} className="min-h-11 rounded-lg border border-slate-500 px-6 font-semibold text-slate-800 hover:bg-slate-100 active:bg-slate-200">
            Cancelar
          </button>
        )}
        <button type="submit" disabled={processing} className="min-h-12 rounded-lg bg-blue-700 px-8 text-lg font-semibold text-white hover:bg-blue-800 active:bg-blue-900 disabled:opacity-70">
          {processing ? 'Buscando…' : 'Buscar vehículos'}
        </button>
      </div>
    </form>
  );
}

export default PeriodSearch;
