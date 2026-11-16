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

function FilterCard({ filters, options, today, initialErrors = {} }) {
  const { data, setData, get, processing, errors, setError, clearErrors } = useForm(filters);
  // A directly opened URL that fails validation redirects here with errors useForm never received; later searches set their own.
  useEffect(() => {
    setError(initialErrors);
  }, []);
  const updatePeriod = (changes) => {
    const period = { ...data, ...changes };
    if (period.start_time && !timeOptionsFor(period.start_date, true).includes(period.start_time)) period.start_time = '';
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
    // Only the clean catalog after an expired pickup resets the form and scroll, so edits made while loading survive.
    const keepsSearch = (page) => page.props.hasSearched || Object.keys(page.props.errors ?? {}).length > 0;
    get('/', { preserveState: keepsSearch, preserveScroll: keepsSearch, replace: true });
  };
  const fieldClass = 'w-full border rounded-lg p-3';
  const errorAttributes = (field) => ({ 'aria-invalid': Boolean(errors[field]), 'aria-describedby': errors[field] ? `error-${field}` : undefined });
  const pickupTimes = timeOptionsFor(data.start_date, true);
  const returnTimes = timeOptionsFor(data.end_date, false);
  const isSundayPickup = Boolean(data.start_date) && pickupTimes.length === 0;
  return (
    <section className="max-w-6xl mx-auto">
      <form onSubmit={search} className="bg-white rounded-2xl shadow-xl p-8">
        <h2 className="text-2xl font-bold mb-6">Encuentra tu vehículo</h2>
        <div className="grid grid-cols-1 md:grid-cols-3 gap-6">
          <div>
            <label htmlFor="pickup-location" className="block mb-2 font-medium">Lugar de retiro</label>
            <select id="pickup-location" {...errorAttributes('pickup_location')} className={fieldClass} value={data.pickup_location} onChange={(event) => setData('pickup_location', event.target.value)}>
              <option value="Limache">Limache</option>
            </select>
            {errors.pickup_location && <p id="error-pickup_location" role="alert" className="mt-2 text-sm text-red-600">{errors.pickup_location}</p>}
          </div>
          <div>
            <label htmlFor="pickup-date" className="block mb-2 font-medium">Fecha de retiro</label>
            <input id="pickup-date" {...errorAttributes('start_date')} type="date" required value={data.start_date} min={today} onChange={changeStartDate} className={fieldClass} />
            {errors.start_date && <p id="error-start_date" role="alert" className="mt-2 text-sm text-red-600">{errors.start_date}</p>}
          </div>
          <div>
            <label htmlFor="return-date" className="block mb-2 font-medium">Fecha de devolución</label>
            <input id="return-date" {...errorAttributes('end_date')} type="date" required value={data.end_date} min={data.start_date || today} onChange={(event) => updatePeriod({ end_date: event.target.value })} className={fieldClass} />
            {errors.end_date && <p id="error-end_date" role="alert" className="mt-2 text-sm text-red-600">{errors.end_date}</p>}
          </div>
          <div>
            <label htmlFor="pickup-time" className="block mb-2 font-medium">Hora de retiro</label>
            <select id="pickup-time" {...errorAttributes('start_time')} aria-describedby={[isSundayPickup && 'pickup-time-notice', errors.start_time && 'error-start_time'].filter(Boolean).join(' ') || undefined} required value={data.start_time || ''} onChange={(event) => updatePeriod({ start_time: event.target.value })} className={fieldClass}>
              <option value="">Selecciona una hora</option>
              {pickupTimes.map((time) => <option key={time} value={time}>{time}</option>)}
            </select>
            {isSundayPickup && <p id="pickup-time-notice" role="alert" className="mt-2 text-sm text-red-600">No se permiten retiros los domingos.</p>}
            {errors.start_time && <p id="error-start_time" role="alert" className="mt-2 text-sm text-red-600">{errors.start_time}</p>}
          </div>
          <div>
            <label htmlFor="return-time" className="block mb-2 font-medium">Hora de devolución</label>
            <select id="return-time" {...errorAttributes('end_time')} required value={data.end_time || ''} onChange={(event) => setData('end_time', event.target.value)} className={fieldClass}>
              <option value="">Selecciona una hora</option>
              {returnTimes.map((time) => <option key={time} value={time} disabled={Boolean(data.start_date && data.start_date === data.end_date && data.start_time && time <= data.start_time)}>{time}</option>)}
            </select>
            {errors.end_time && <p id="error-end_time" role="alert" className="mt-2 text-sm text-red-600">{errors.end_time}</p>}
          </div>
        </div>
        <div className="mt-6 border-t pt-6 grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-6">
          <div>
            <label htmlFor="transmission" className="block mb-2 font-medium">Transmisión</label>
            <select id="transmission" {...errorAttributes('transmission')} className={fieldClass} value={data.transmission || ''} onChange={(event) => setData('transmission', event.target.value)}>
              <option value="">Cualquiera</option>
              {options.transmissions.map((value) => <option key={value} value={value}>{value}</option>)}
            </select>
            {errors.transmission && <p id="error-transmission" role="alert" className="mt-2 text-sm text-red-600">{errors.transmission}</p>}
          </div>
          <div>
            <label htmlFor="category" className="block mb-2 font-medium">Tipo</label>
            <select id="category" {...errorAttributes('category')} className={fieldClass} value={data.category || ''} onChange={(event) => setData('category', event.target.value)}>
              <option value="">Cualquiera</option>
              {options.categories.map((value) => <option key={value} value={value}>{value}</option>)}
            </select>
            {errors.category && <p id="error-category" role="alert" className="mt-2 text-sm text-red-600">{errors.category}</p>}
          </div>
          <div>
            <label htmlFor="min-price" className="block mb-2 font-medium">Precio mínimo diario (CLP)</label>
            <input id="min-price" {...errorAttributes('min_price')} type="number" min="0" step="0.01" value={data.min_price ?? ''} onChange={(event) => { setData('min_price', event.target.value); clearErrors('min_price', 'max_price'); }} className={fieldClass} />
            {errors.min_price && <p id="error-min_price" role="alert" className="mt-2 text-sm text-red-600">{errors.min_price}</p>}
          </div>
          <div>
            <label htmlFor="max-price" className="block mb-2 font-medium">Precio máximo diario (CLP)</label>
            <input id="max-price" {...errorAttributes('max_price')} type="number" min="0" step="0.01" value={data.max_price ?? ''} onChange={(event) => { setData('max_price', event.target.value); clearErrors('max_price'); }} className={fieldClass} />
            {errors.max_price && <p id="error-max_price" role="alert" className="mt-2 text-sm text-red-600">{errors.max_price}</p>}
          </div>
        </div>
        <div className="mt-6 flex justify-end">
          <button type="submit" disabled={processing} className="w-full md:w-auto bg-blue-600 text-white rounded-lg px-8 py-3 hover:bg-blue-700 transition disabled:opacity-60 disabled:cursor-wait">
            {processing ? 'Buscando…' : 'Buscar vehículos'}
          </button>
        </div>
      </form>
    </section>
  );
}
export default FilterCard;
