import Navbar from "../components/Navbar";
import DashboardSidebar from "../components/DashboardSidebar";
import DashboardContent from "../components/DashboardContent";
import { useState } from "react";
import { useParams } from "react-router-dom";
import users from "../components/Users"

function Dashboard() {
    const [section, setSection] = useState("vehiculos");
    const {id} = useParams();

    const user = users.find(
        (user) => user.id === Number(id)
    );

    if (!user) {
        return (
            <div className="min-h-screen flex items-center justify-center">
                <h1 className="text-2xl font-bold">
                    Usuario no encontrado
                </h1>
            </div>
        );
    }


    return (
        <div className="min-h-screen bg-gray-100">

            <Navbar />

            <div className="flex">

                <DashboardSidebar
                    user={user}
                    section={section}
                    setSection={setSection}
                />

                <DashboardContent
                    user={user}
                    section={section}
                />

            </div>

        </div>
    );
}

export default Dashboard;