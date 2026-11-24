import { useEffect, useState } from 'react';
import { useForm } from '@inertiajs/react';
import { FieldError, fieldClass } from './PeriodSearch';

const filterFields = ['transmission', 'category', 'min_price', 'max_price'];
// Number inputs without the browser's spinner arrows.
const priceClass = `${fieldClass} [appearance:textfield] [&::-webkit-inner-spin-button]:appearance-none [&::-webkit-outer-spin-button]:appearance-none`;

/** Vehicle filters for the current search: a bar above the results on desktop, behind «Filtros» on mobile. */
function FilterCard({ filters, options, initialErrors = {} }) {
  const { data, setData, get, transform, processing, errors, setError, clearErrors } = useForm(filters);
  const [isOpen, setIsOpen] = useState(() => filterFields.some((field) => initialErrors[field]));
  // A directly opened URL that fails validation redirects here with errors useForm never received; later searches set their own.
  useEffect(() => {
    setError(initialErrors);
  }, []);
  const activeCount = filterFields.filter((field) => filled(filters[field])).length;
  const apply = (event) => {
    event.preventDefault();
    // The period comes from the current results, which «Cambiar fechas» may have changed since this form mounted.
    transform((form) => ({ ...filters, ...Object.fromEntries(filterFields.map((field) => [field, form[field] ?? ''])) }));
    get('/vehiculos', { preserveState: true, preserveScroll: true });
  };
  const errorAttributes = (field) => ({ 'aria-invalid': Boolean(errors[field]), 'aria-describedby': errors[field] ? `error-${field}` : undefined });
  const labelClass = 'mb-1.5 block text-sm font-medium text-slate-800';

  return (
    <section aria-labelledby="filters-title" className="mb-6">
      <h2 id="filters-title" className="sr-only">Filtros</h2>
      <button
        type="button"
        className="inline-flex min-h-11 items-center gap-2 rounded-lg border border-slate-500 bg-white px-4 font-semibold text-slate-800 hover:bg-slate-100 active:bg-slate-200 md:hidden"
        aria-expanded={isOpen}
        aria-controls="vehicle-filters"
        onClick={() => setIsOpen((open) => !open)}
      >
        Filtros{activeCount > 0 && <span className="rounded bg-blue-700 px-1.5 text-sm text-white">{activeCount}<span className="sr-only"> activos</span></span>}
      </button>
      <form id="vehicle-filters" onSubmit={apply} className={`${isOpen ? 'mt-3 grid' : 'hidden'} grid-cols-1 gap-4 rounded-xl border border-slate-200 bg-white p-4 md:mt-0 md:grid md:grid-cols-2 lg:grid-cols-[1fr_1fr_1fr_1fr_auto] lg:items-start`}>
        <div>
          <label htmlFor="category" className={labelClass}>Tipo</label>
          <select id="category" {...errorAttributes('category')} className={fieldClass} value={data.category || ''} onChange={(event) => setData('category', event.target.value)}>
            <option value="">Cualquiera</option>
            {options.categories.map((value) => <option key={value} value={value}>{value}</option>)}
          </select>
          <FieldError field="category" errors={errors} />
        </div>
        <div>
          <label htmlFor="transmission" className={labelClass}>Transmisión</label>
          <select id="transmission" {...errorAttributes('transmission')} className={fieldClass} value={data.transmission || ''} onChange={(event) => setData('transmission', event.target.value)}>
            <option value="">Cualquiera</option>
            {options.transmissions.map((value) => <option key={value} value={value}>{value}</option>)}
          </select>
          <FieldError field="transmission" errors={errors} />
        </div>
        <div>
          <label htmlFor="min-price" className={labelClass}>Precio diario mínimo (CLP)</label>
          <input id="min-price" {...errorAttributes('min_price')} type="number" inputMode="numeric" min="0" step="1" value={data.min_price ?? ''} onChange={(event) => { setData('min_price', event.target.value); clearErrors('min_price', 'max_price'); }} className={priceClass} />
          <FieldError field="min_price" errors={errors} />
        </div>
        <div>
          <label htmlFor="max-price" className={labelClass}>Precio diario máximo (CLP)</label>
          <input id="max-price" {...errorAttributes('max_price')} type="number" inputMode="numeric" min="0" step="1" value={data.max_price ?? ''} onChange={(event) => { setData('max_price', event.target.value); clearErrors('max_price'); }} className={priceClass} />
          <FieldError field="max_price" errors={errors} />
        </div>
        <div className="md:col-span-2 lg:col-span-1">
          {/* Same height as a field label, so the button lines up with the inputs on one row. */}
          <span aria-hidden="true" className={`${labelClass} max-lg:hidden`}>&nbsp;</span>
          <button type="submit" disabled={processing} className="min-h-11 w-full rounded-lg bg-blue-700 px-5 font-semibold text-white hover:bg-blue-800 active:bg-blue-900 disabled:opacity-70">
            {processing ? 'Aplicando…' : 'Aplicar filtros'}
          </button>
        </div>
      </form>
    </section>
  );
}

function filled(value) {
  return value !== null && value !== undefined && value !== '';
}

export default FilterCard;
