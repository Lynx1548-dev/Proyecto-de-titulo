import {
    BrowserRouter,
    Routes,
    Route
} from "react-router-dom";

import Home from "../pages/Home";
import RequestRental from "../pages/RequestRental";


function AppRouter() {

    return (
        <BrowserRouter>

            <Routes>

                <Route
                    path="/"
                    element={<Home />}
                />

                <Route
                    path="/solicitud"
                    element={<RequestRental />}
                />

                <Route
                    path="/solicitud/:id"
                    element={<RequestRental />}
                />

            </Routes>

        </BrowserRouter>
    );
}


export default AppRouter;