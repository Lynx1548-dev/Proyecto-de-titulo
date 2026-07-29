import VehicleSummary from "../components/VehicleSummary";
import RentalForm from "../components/RentalForm";
import CustomerForm from "../components/CustomerForm";
import Navbar from "../components/Navbar";
import { useState } from "react";
import { useParams } from "react-router-dom";
import vehicles from "../components/vehicles";
import AlertModal from "../components/AlertModal";

function RequestRental() {
    const { id } = useParams();
    const titulo = "Datos del arrendatario";
    const vehiculo = vehicles.find(
        (vehiculo) => vehiculo.id === Number(id)
    );
    const [fechaInicio, setFechaInicio] = useState("");
    const [fechaFin, setFechaFin] = useState("");

    const [alertOpen, setAlertOpen] = useState(false);
    const [alertTitle, setAlertTitle] = useState("");
    const [alertDescription, setAlertDescription] = useState("");

    const [formData, setFormData] = useState({
        nombre: "",
        apellido: "",
        rut: "",
        correo: "",
        telefono: "",
        //password: "",
        //confirmPassword: "",
    });

    let dias = 0;
    
    if (fechaInicio && fechaFin) {
        const inicio = new Date(fechaInicio);
        const fin = new Date(fechaFin);

        const diferencia = fin - inicio;

        if (diferencia >= 0) {
            dias = Math.ceil(diferencia / (1000 * 60 * 60 * 24));

            if (dias === 0) {
                dias = 1;
            }
        }
    }
    let total = dias * vehiculo.precio;
    
    const handleChange = (e) => {

        setFormData({
            ...formData,
            [e.target.name]: e.target.value,
        });
    };
   
    const handleSubmit = () => {

        if (Object.values(formData).some((valor) => valor.trim() === "")) {
            setAlertTitle("Campos incompletos");
            setAlertDescription("Debe completar todos los campos.");
            setAlertOpen(true);
            return;
        }

    };
    
  
    
  return (
    <>
    <Navbar/>
    <main className="min-h-screen bg-slate-100 p-10">

      <h1 className="text-4xl font-bold mb-8">
        Solicitar arriendo
      </h1>

      <div className="grid grid-cols-1 lg:grid-cols-3 gap-8">

        {/* Columna izquierda */}
        <div className="lg:col-span-2 space-y-8">

            <RentalForm

            fechaInicio={fechaInicio}
            fechaFin={fechaFin}

            setFechaInicio={setFechaInicio}
            setFechaFin={setFechaFin}

            />

            <CustomerForm 
                titulo={titulo}
                formData={formData}
                handleChange={handleChange}
            />
            <div className="lg:col-span-2 mt-8">

            <button
                className="w-full bg-blue-600 text-white py-4 rounded-xl text-lg font-semibold hover:bg-blue-700 transition-colors"
                onClick = {handleSubmit}
            >
                Enviar solicitud
            </button>

            </div>
        </div>

        {/* Columna derecha */}
        <div className="sticky top-8 self-start">

            <VehicleSummary
                marca={vehiculo.marca}
                modelo={vehiculo.modelo}
                tipo={vehiculo.tipo}
                anio={vehiculo.anio}
                combustible={vehiculo.combustible}
                transmision={vehiculo.transmision}
                pasajeros={vehiculo.pasajeros}
                precio={vehiculo.precio}
                imagen={vehiculo.imagen}
                dias = {dias}
                total = {total}
            />

        </div>

      </div>
        
    </main>
    <AlertModal
        open={alertOpen}
        title={alertTitle}
        description={alertDescription}
        onClose={() => setAlertOpen(false)}
    />

    </>
    
  );
}

export default RequestRental;