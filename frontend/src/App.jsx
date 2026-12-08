import { Routes, Route, Navigate } from "react-router-dom";
import { useModal } from "@/context/ModalContext.jsx";
import Modal from "@/components/ui/Modal.jsx";
import RegisterForm from "@/pages/auth/RegisterForm.jsx";
import ProtectedRoute from "@/components/shared/ProtectedRoute.jsx";
import HomeRedirect from "@/components/shared/HomeRedirect.jsx";
import { MEMBER_ROLES } from "@/utils/roles.js";

import Header from "@/components/layout/Header/Header.jsx";
import Footer from "@/components/layout/Footer/Footer.jsx";

import StartseitePage from "@/pages/public/StartseitePage/StartseitePage.jsx";
import UeberUnsPage from "@/pages/public/UeberUnsPage.jsx";
import KontaktPage from "@/pages/public/KontaktPage.jsx";
import LoginPage from "@/pages/auth/LoginPage.jsx";
import PasswortVergessenPage from '@/pages/auth/PasswortVergessenPage.jsx';
import DashboardLayout from "@/pages/dashboard/components/DashboardLayout.jsx";
import DashboardPage from "@/pages/dashboard/DashboardPage.jsx";
import ZaehlerPage from "@/pages/dashboard/ZaehlerPage.jsx";
import RechnungenPage from "@/pages/dashboard/RechnungenPage.jsx";
import BenachrichtigungenPage from "@/pages/dashboard/BenachrichtigungenPage.jsx";
import ParzellenPage from "@/pages/parzellen/ParzellenPage.jsx";
import ParzellenDetailPage from "@/pages/parzellen/ParzellenDetailPage.jsx";
import WartelistePage from "@/pages/warteliste/WartelistePage.jsx";
import GeraetePage from "@/pages/geraete/GeraetePage.jsx";
import SchwarztesBrettPage from "@/pages/schwarzesbrett/SchwarztesBrettPage.jsx";
import ProfilPage from "@/pages/profil/ProfilPage.jsx";
import EinstellungenPage from "@/pages/einstellungen/EinstellungenPage.jsx";
import NotFoundPage from "@/pages/NotFoundPage.jsx";
import DatenschutzPage from '@/pages/public/DatenschutzPage.jsx';
import ImpressumPage from '@/pages/public/ImpressumPage.jsx';
import RegelnPage from "@/pages/regeln/RegelnPage.jsx";

import AdminPage from "@/pages/admin/AdminPage.jsx";

export default function App() {
    const { modal, closeModal } = useModal();

    return (
        <>
            <Header />
            <main>
                <Routes>
                    <Route path="/" element={<StartseitePage />} />
                    <Route path="/ueber-uns" element={<UeberUnsPage />} />
                    <Route path="/kontakt" element={<KontaktPage />} />
                    <Route path="/login" element={<LoginPage />} />
                    <Route path="/passwort-vergessen" element={<PasswortVergessenPage />} />
                    <Route path="/datenschutz" element={<DatenschutzPage />} />
                    <Route path="/impressum"   element={<ImpressumPage />} />
                    <Route path="/regeln" element={<RegelnPage />} />

                    {/* Alle angemeldeten Rollen (auch Bewerber) */}
                    <Route element={<ProtectedRoute />}>
                        <Route path="/dashboard" element={<HomeRedirect />} />
                        <Route path="/warteliste" element={<WartelistePage />} />
                        <Route path="/profil" element={<ProfilPage />} />
                        <Route path="/einstellungen" element={<EinstellungenPage />} />
                        <Route
                            path="/benachrichtigungen"
                            element={
                                <div className="container">
                                    <BenachrichtigungenPage />
                                </div>
                            }
                        />
                    </Route>

                    {/* Pächter und Vorstand: Bewerber werden zur Warteliste umgeleitet */}
                    <Route element={<ProtectedRoute roles={MEMBER_ROLES} />}>
                        <Route path="/mein-garten" element={<DashboardLayout />}>
                            <Route index element={<DashboardPage />} />
                            <Route path="zaehler" element={<ZaehlerPage />} />
                            <Route path="rechnungen" element={<RechnungenPage />} />
                            <Route path="benachrichtigungen" element={<BenachrichtigungenPage />} />
                        </Route>
                        <Route path="/parzellen" element={<ParzellenPage />} />
                        <Route
                            path="/parzellen/:id"
                            element={<ParzellenDetailPage />}
                        />
                        <Route
                            path="/warteliste"
                            element={<WartelistePage />}
                        />
                        {/* Alte Links (Erinnerungen, Benachrichtigungen) führen zum Geräteverleih */}
                        <Route
                            path="/gemeinschaft"
                            element={<Navigate to="/geraete" replace />}
                        />
                        <Route
                            path="/schwarzes-brett"
                            element={<SchwarztesBrettPage />}
                        />
                        <Route path="/profil" element={<ProfilPage />} />
                        <Route
                            path="/einstellungen"
                            element={<EinstellungenPage />}
                        />
                    </Route>

                    {/* Nur Vorstand: Pächter und Bewerber werden zum Dashboard umgeleitet, Gäste zum Login */}
                    <Route element={<ProtectedRoute roles={["paechter", "vorstand"]} />}>
                        <Route path="/geraete" element={<GeraetePage />} />
                    </Route>

                    <Route element={<ProtectedRoute roles={["vorstand"]} />}>
                        <Route path="/admin" element={<AdminPage />} />
                    </Route>

                    <Route path="*" element={<NotFoundPage />} />
                </Routes>
            </main>
            <Footer />

            {/* Register-Modal */}
            <Modal isOpen={modal === "register"} onClose={closeModal}>
                <RegisterForm onClose={closeModal} />
            </Modal>
        </>
    );
}
