import VehiclesSection from "../sections/VehiclesSection";
import RequestsSection from "../sections/RequestsSection";
import RentalsSection from "../sections/RentalsSection";
import EmployeesSection from "../sections/EmployeesSection";
import ReportsSection from "../sections/ReportsSection";
import ClientsSection from "../sections/ClientsSection";
import MaintenanceSection from "../sections/MaintenanceSection";


function DashboardContent({ section }) {

    const renderSection = () => {
        switch (section) {
            case "vehiculos":
                return <VehiclesSection />;

            case "solicitudes":
                return <RequestsSection />;

            case "reservas":
                return <RentalsSection />;
            case "mantenimiento":
                return <MaintenanceSection/>;

            case "empleados":
                return <EmployeesSection />;
            case "clientes":
                return <ClientsSection />;

            case "reportes":
                return <ReportsSection />;

            default:
                return <VehiclesSection />;
        }
    };

    return (
        <main className="flex-1 p-8 overflow-y-auto">
            {renderSection()}
        </main>
    );
}

export default DashboardContent;