import React from "react";

/**
 * Giriş ve kayıt sayfaları: solda defter kapağı (cilt bezi, etiket), sağda kâğıt üzerinde form.
 * Mobilde kapak üstte ince bir şerit olur.
 */
export default function AuthLayout({ title, children }: { title: string; children: React.ReactNode }) {
    return (
        <div className="grid min-h-screen lg:grid-cols-[minmax(0,1fr)_minmax(0,1.1fr)]">
            <aside className="relative flex flex-col justify-between overflow-hidden bg-cloth px-6 py-6 text-cloth-ink lg:px-12 lg:py-12">
                {/* Kapak dikiş çizgisi */}
                <div className="pointer-events-none absolute inset-3 rounded-[6px] border border-dashed border-cloth-ink/20 lg:inset-6" aria-hidden />
                <p className="relative font-serif text-xl font-semibold">Finance Master</p>

                {/* Kapak etiketi */}
                <div className="relative hidden max-w-sm self-center border-2 border-cloth-ink/70 px-8 py-7 text-center lg:block">
                    <div className="border-y border-cloth-ink/40 py-4">
                        <p className="font-serif text-[2rem] leading-tight font-semibold">Kişisel Defter</p>
                        <p className="mt-2 text-sm text-cloth-muted">Gelir · Gider · Bütçe · Hedef</p>
                    </div>
                </div>

                <p className="relative hidden max-w-[36ch] text-sm text-cloth-muted lg:block">
                    Ayın durumunu tek bakışta gör: ne girdi, ne çıktı, hangi bütçe sınıra yaklaştı.
                </p>
            </aside>

            <div className="flex items-start justify-center bg-paper px-5 py-10 sm:items-center lg:px-12">
                <div className="settle w-full max-w-sm">
                    <h1 className="border-b border-ink pb-2 font-serif text-[2rem] font-semibold tracking-[-0.01em]">{title}</h1>
                    <div className="mt-6">{children}</div>
                </div>
            </div>
        </div>
    );
}
