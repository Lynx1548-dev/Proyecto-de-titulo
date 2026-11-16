import FilterCard from "../Components/FilterCard";
import Navbar from "../Components/Navbar";
import FleetCatalog from "../Components/FleetCatalog";
import { Head, usePage } from '@inertiajs/react';
function Home({ vehicles = [], filters, filterOptions, today, hasSearched }) {
  const { flash, errors } = usePage().props;
  return (
    <>
      <Head title="Catálogo de vehículos" />
      <Navbar />
      <main className="p-10">
        <h1 className="text-4xl font-bold mb-8">
          Un vehículo a su comodidad.
        </h1>

        {flash?.success && <div role="status" className="mb-6 rounded-xl border border-green-200 bg-green-50 p-4 text-green-800">{flash.success}</div>}
        {flash?.notice && <div role="status" className="mb-6 rounded-xl border border-blue-200 bg-blue-50 p-4 text-blue-800">{flash.notice}</div>}

        <FilterCard filters={filters} options={filterOptions} today={today} initialErrors={errors} />
        {hasSearched ? <FleetCatalog vehicles={vehicles} /> : <p className="mt-10 text-center text-gray-600">Selecciona las fechas y pulsa «Buscar vehículos» para ver el catálogo.</p>}
      </main>
      
    </>
  );
}

export default Home;
