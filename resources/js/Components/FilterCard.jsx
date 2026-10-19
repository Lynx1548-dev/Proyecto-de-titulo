import { useForm } from '@inertiajs/react';

function FilterCard({ filters, options, today }) {
  const { data, setData, get, processing, errors, clearErrors } = useForm(filters);
  const changeStartDate = (event) => {
    const start = event.target.value;
    setData({ ...data, start_date: start, end_date: data.end_date < start ? start : data.end_date });
    clearErrors('start_date', 'end_date');
  };
  const search = (event) => {
    event.preventDefault();
    get('/', { preserveState: true, preserveScroll: true, replace: true });
  };
  const fieldClass = 'w-full border rounded-lg p-3';
  return (
    <section className="max-w-6xl mx-auto">
      <form onSubmit={search} className="bg-white rounded-2xl shadow-xl p-8">
        <h2 className="text-2xl font-bold mb-6">Encuentra tu vehículo</h2>
        <div className="grid grid-cols-1 md:grid-cols-3 gap-6">
          <div>
            <label htmlFor="pickup-location" className="block mb-2 font-medium">Lugar de retiro</label>
            <select id="pickup-location" className={fieldClass} value={data.pickup_location} onChange={(event) => setData('pickup_location', event.target.value)}>
              <option value="Limache">Limache</option>
            </select>
            {errors.pickup_location && <p className="mt-2 text-sm text-red-600">{errors.pickup_location}</p>}
          </div>
          <div>
            <label htmlFor="pickup-date" className="block mb-2 font-medium">Fecha de retiro</label>
            <input id="pickup-date" type="date" required value={data.start_date} min={today} onChange={changeStartDate} className={fieldClass} />
            {errors.start_date && <p className="mt-2 text-sm text-red-600">{errors.start_date}</p>}
          </div>
          <div>
            <label htmlFor="return-date" className="block mb-2 font-medium">Fecha de devolución</label>
            <input id="return-date" type="date" required value={data.end_date} min={data.start_date || today} onChange={(event) => setData('end_date', event.target.value)} className={fieldClass} />
            {errors.end_date && <p className="mt-2 text-sm text-red-600">{errors.end_date}</p>}
          </div>
          <div>
            <label htmlFor="transmission" className="block mb-2 font-medium">Transmisión</label>
            <select id="transmission" className={fieldClass} value={data.transmission || ''} onChange={(event) => setData('transmission', event.target.value)}>
              <option value="">Cualquiera</option>
              {options.transmissions.map((value) => <option key={value} value={value}>{value}</option>)}
            </select>
            {errors.transmission && <p className="mt-2 text-sm text-red-600">{errors.transmission}</p>}
          </div>
          <div>
            <label htmlFor="category" className="block mb-2 font-medium">Tipo</label>
            <select id="category" className={fieldClass} value={data.category || ''} onChange={(event) => setData('category', event.target.value)}>
              <option value="">Cualquiera</option>
              {options.categories.map((value) => <option key={value} value={value}>{value}</option>)}
            </select>
            {errors.category && <p className="mt-2 text-sm text-red-600">{errors.category}</p>}
          </div>
          <div>
            <label htmlFor="min-price" className="block mb-2 font-medium">Precio mínimo diario (CLP)</label>
            <input id="min-price" type="number" min="0" step="0.01" value={data.min_price ?? ''} onChange={(event) => { setData('min_price', event.target.value); clearErrors('min_price', 'max_price'); }} className={fieldClass} />
            {errors.min_price && <p className="mt-2 text-sm text-red-600">{errors.min_price}</p>}
          </div>
          <div>
            <label htmlFor="max-price" className="block mb-2 font-medium">Precio máximo diario (CLP)</label>
            <input id="max-price" type="number" min="0" step="0.01" value={data.max_price ?? ''} onChange={(event) => { setData('max_price', event.target.value); clearErrors('max_price'); }} className={fieldClass} />
            {errors.max_price && <p className="mt-2 text-sm text-red-600">{errors.max_price}</p>}
          </div>
          <div className="flex items-end">
            <button type="submit" disabled={processing} className="w-full bg-blue-600 text-white rounded-lg p-3 hover:bg-blue-700 transition disabled:opacity-60 disabled:cursor-wait">
              {processing ? 'Buscando…' : 'Buscar vehículos'}
            </button>
          </div>
        </div>
      </form>
    </section>
  );
}
export default FilterCard;
