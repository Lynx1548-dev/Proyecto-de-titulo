import Navbar from "../components/Navbar";
import DashboardSidebar from "../components/DashboardSidebar";
import DashboardContent from "../components/DashboardContent";
import { useState } from "react";

function Dashboard() {
    const [section, setSection] = useState("vehiculos");

    // Más adelante este valor vendrá desde el login
    const role = "Administrador";

    return (
        <div className="min-h-screen bg-gray-100">

            <Navbar />

            <div className="flex">

                <DashboardSidebar
                    role={role}
                    section={section}
                    setSection={setSection}
                />

                <DashboardContent
                    role={role}
                    section={section}
                />

            </div>

        </div>
    );
}

export default Dashboard;