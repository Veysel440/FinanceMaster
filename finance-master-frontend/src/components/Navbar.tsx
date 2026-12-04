import React, { useState } from "react";
import Link from "next/link";
import { useRouter } from "next/router";
import { LogOut, Menu, X } from "lucide-react";
import toast from "react-hot-toast";
import { useAuth } from "../context/AuthContext";
import ProfileAvatar from "./ProfileAvatar";
import ThemeSwitch from "./ThemeSwitch";

const navLinks = [
    { href: "/", label: "Genel Bakış" },
    { href: "/transactions", label: "İşlemler" },
    { href: "/budgets", label: "Bütçeler" },
    { href: "/goals", label: "Hedefler" },
    { href: "/reports", label: "Raporlar" },
    { href: "/categories", label: "Kategoriler" },
    { href: "/notifications", label: "Bildirimler" },
    { href: "/settings", label: "Ayarlar" },
];

const Navbar: React.FC = () => {
    const [open, setOpen] = useState(false);
    const { user, logout } = useAuth();
    const router = useRouter();

    const handleLogout = async () => {
        await logout();
        toast.success("Çıkış yapıldı.");
        router.replace("/login");
    };

    return (
        <nav aria-label="Ana menü" className="relative flex w-full items-center justify-between bg-blue-600 px-4 py-2 text-white">
            <Link href="/" className="whitespace-nowrap text-xl font-bold">Finance Master</Link>

            {user && (
                <>
                    <button
                        className="lg:hidden"
                        onClick={() => setOpen((o) => !o)}
                        aria-label={open ? "Menüyü kapat" : "Menüyü aç"}
                        aria-expanded={open}
                    >
                        {open ? <X size={28} /> : <Menu size={28} />}
                    </button>
                    <ul
                        className={`${open ? "block" : "hidden"} absolute left-0 right-0 top-full z-50 items-center gap-3 bg-blue-700 p-4 text-sm lg:static lg:flex lg:bg-transparent lg:p-0 xl:gap-4 xl:text-base`}
                    >
                        {navLinks.map((link) => (
                            <li key={link.href} className="mb-2 whitespace-nowrap lg:mb-0">
                                <Link
                                    href={link.href}
                                    aria-current={router.pathname === link.href ? "page" : undefined}
                                    className={`hover:underline ${router.pathname === link.href ? "font-semibold underline" : ""}`}
                                    onClick={() => setOpen(false)}
                                >
                                    {link.label}
                                </Link>
                            </li>
                        ))}
                        <li className="mb-2 whitespace-nowrap lg:mb-0"><ThemeSwitch /></li>
                        <li className="flex items-center gap-3">
                            <Link href="/profile" aria-label="Profil" onClick={() => setOpen(false)}>
                                <ProfileAvatar user={user} size={36} />
                            </Link>
                            <button onClick={handleLogout} className="inline-flex items-center gap-1 hover:underline">
                                <LogOut size={18} aria-hidden /> Çıkış
                            </button>
                        </li>
                    </ul>
                </>
            )}
        </nav>
    );
};

export default Navbar;
