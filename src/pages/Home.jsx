import FilterCard from "../components/FilterCard";
import Navbar from "../components/Navbar";
import CarCard from "../components/CarCard";
import FleetCatalog from "../components/FleetCatalog";
function Home() {
  return (
    <>
      <Navbar />
      <main className="p-10">
        <h1 className="text-4xl font-bold mb-8">
          Un vehículo a su comodidad.
        </h1>

        <FilterCard></FilterCard>
        <FleetCatalog></FleetCatalog>
      </main>
      
    </>
  );
}

export default Home;