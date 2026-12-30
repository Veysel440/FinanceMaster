import { useQueryClient } from "@tanstack/react-query";
import { router } from "expo-router";
import { useState } from "react";
import { Image, View } from "react-native";
import { useTranslations } from "use-intl";
import { request } from "@/api/client";
import type { User } from "@/api/types";
import { ME_KEY, useAuth } from "@/auth/AuthContext";
import { useColors } from "@/theme";
import { Button, Field, LinkRow, Notice, Sheet, Tag, Text } from "@/ui";
import { DeletionBanner } from "@/ui/DeletionBanner";
import { Check, ChevronRight, TriangleAlert } from "@/ui/icons";
import { Page } from "@/ui/Page";
import { pickFile } from "@/ui/pickFile";
import { useWrite } from "@/ui/useWrite";

/** Sunucunun kabul ettiği en büyük fotoğraf (UpdateProfilePhotoRequest). */
const MAX_PHOTO_BYTES = 2 * 1024 * 1024;

export default function Profile() {
    const t = useTranslations("profile");
    const tMobile = useTranslations("mobile.account");
    const client = useQueryClient();
    const { user } = useAuth();
    if (user === null) return null;
    return (
        <Page back title={tMobile("title")} onRefresh={() => client.invalidateQueries({ queryKey: ME_KEY })}>
            {user.is_demo ? <Notice tone="accent">{t("demo.locked")}</Notice> : (
                <>
                    <DeletionBanner />
                    <Security user={user} />
                    <Photo user={user} />
                    <Account key={user.email} user={user} />
                </>
            )}
        </Page>
    );
}

/** Sıradaki adım ve denetimler; web'deki güvenlik özetiyle aynı. */
function Security({ user }: { user: User }) {
    const t = useTranslations("profile");
    const tWeb = useTranslations("web.profile");
    const colors = useColors();
    const { next, recovery_codes_left: codes } = user.security;
    const checks = {
        deletion: user.deletion_scheduled_for === null,
        twoFactor: user.two_factor_enabled,
        // Kapalıyken kurtarma kodu yoktur; satırı da yazılmaz. Sırada o varsa kod azalmıştır.
        ...(codes === null ? {} : { recoveryCodes: codes > 2 }),
        email: user.pending_email === null,
    };
    return (
        <Sheet title={tWeb("security")}>
            <View style={{ padding: 16, gap: 10 }}>
                <Text font="strong" tone={next === "deletion" ? "danger" : "ink"}>{tWeb(`next.${next ?? "none"}`, { count: codes ?? 0 })}</Text>
                {(Object.entries(checks) as [keyof typeof checks & string, boolean][]).map(([key, ok]) => (
                    <View key={key} style={{ flexDirection: "row", alignItems: "center", gap: 8 }}>
                        {ok ? <Check size={17} color={colors.income} /> : <TriangleAlert size={17} color={colors.danger} />}
                        <Text tone={ok ? "ink2" : "ink"} style={{ flex: 1 }}>{tWeb(`${ok ? "checks" : "issues"}.${key}`)}</Text>
                    </View>
                ))}
            </View>
            <View style={{ borderTopWidth: 1, borderColor: colors.rule }}>
                <LinkRow label={t("twoFactor.title")} onPress={() => router.push("/iki-adim")}>
                    <Tag tone={user.two_factor_enabled ? "income" : "ink2"}>{t(user.two_factor_enabled ? "twoFactor.on" : "twoFactor.off")}</Tag>
                </LinkRow>
                <LinkRow label={t("password.title")} onPress={() => router.push("/sifre")}><ChevronRight size={18} color={colors.ink3} /></LinkRow>
            </View>
        </Sheet>
    );
}

function Photo({ user }: { user: User }) {
    const t = useTranslations("profile.photo");
    const tWeb = useTranslations("web.profile");
    const client = useQueryClient();
    const colors = useColors();
    const { busy, error, setError, act } = useWrite();
    const refresh = () => client.invalidateQueries({ queryKey: ME_KEY });

    const upload = async () => {
        const picked = await pickFile(MAX_PHOTO_BYTES, ["image/jpeg", "image/png"]).catch(() => "failed" as const);
        if (picked === null) return;
        if (picked === "tooBig" || picked === "failed") return setError(t(picked === "tooBig" ? "tooLarge" : "uploadFailed"));
        const body = new FormData();
        body.append("profile_photo", picked.part as Blob);
        await act({ name: "photo", send: async () => { await request("POST", "/profile/photo", { body }); await refresh(); }, done: t("updated"), failed: t("uploadFailed") });
    };

    return (
        <Sheet title={t("ariaLabel")}>
            <View style={{ padding: 16, gap: 12 }}>
                <View style={{ flexDirection: "row", alignItems: "center", gap: 16 }}>
                    {user.profile_photo_url ? (
                        <Image source={{ uri: user.profile_photo_url }} accessibilityLabel={tWeb("photoAlt")} style={{ width: 64, height: 64, borderRadius: 32, borderWidth: 1, borderColor: colors.rule }} />
                    ) : (
                        <View style={{ width: 64, height: 64, borderRadius: 32, alignItems: "center", justifyContent: "center", backgroundColor: colors.paper2 }}>
                            <Text size="heading" font="serif" tone="ink2">{user.name.charAt(0).toLocaleUpperCase(user.locale)}</Text>
                        </View>
                    )}
                    <Text size="small" tone="ink3" style={{ flex: 1 }}>{t("hint")}</Text>
                </View>
                {error !== null && <Notice>{error}</Notice>}
                <Button variant="quiet" label={busy === "photo" ? t("uploading") : t("upload")} busy={busy === "photo"} disabled={busy !== null} onPress={() => void upload()} />
                {user.profile_photo_url && (
                    <Button variant="quiet" label={t("remove")} busy={busy === "remove"} disabled={busy !== null}
                        onPress={() => void act({ name: "remove", send: async () => { await request("DELETE", "/profile/photo"); await refresh(); }, done: t("removed"), failed: t("removeFailed") })} />
                )}
            </View>
        </Sheet>
    );
}

/** Ad hemen değişir; yeni e-posta, o adresteki bağlantı açılınca. */
function Account({ user }: { user: User }) {
    const t = useTranslations("profile.account");
    const client = useQueryClient();
    const { busy, act } = useWrite();
    const [name, setName] = useState(user.name);
    const [email, setEmail] = useState(user.email);
    const [password, setPassword] = useState("");
    const [saved, setSaved] = useState<string | null>(null);
    const emailChanged = email.trim().toLowerCase() !== user.email.toLowerCase();
    const refresh = () => client.invalidateQueries({ queryKey: ME_KEY });

    const send = async () => {
        setSaved(null);
        const { data } = await request<{ data: { email_change_pending: boolean } }>("PUT", "/profile", {
            body: { name: name.trim(), email: email.trim(), ...(emailChanged ? { current_password: password } : {}) },
        });
        await refresh();
        setEmail(user.email);
        setPassword("");
        setSaved(t(data.email_change_pending ? "verificationSent" : "updated"));
    };

    return (
        <Sheet title={t("title")}>
            <View style={{ padding: 16, gap: 16 }}>
                {user.pending_email && (
                    <>
                        <Notice tone="accent">{t("pending", { email: user.pending_email })}</Notice>
                        <Button variant="quiet" label={t("cancelPending")} busy={busy === "cancel"} disabled={busy !== null}
                            onPress={() => void act({ name: "cancel", send: async () => { await request("DELETE", "/profile/email-change"); setSaved(null); await refresh(); }, done: t("cancelled"), failed: t("cancelFailed") })} />
                    </>
                )}
                <Field label={t("name")} value={name} onChangeText={setName} maxLength={255} autoComplete="name" textContentType="name" />
                <Field label={t("email")} value={email} onChangeText={setEmail} maxLength={255} autoCapitalize="none" autoCorrect={false} autoComplete="email" keyboardType="email-address" textContentType="emailAddress" />
                {emailChanged && <Field label={`${t("currentPassword")} ${t("currentPasswordHint")}`} value={password} onChangeText={setPassword} secureTextEntry autoComplete="current-password" textContentType="password" />}
                {saved !== null && !user.pending_email && <Notice tone="accent">{saved}</Notice>}
                <Button label={busy === "save" ? t("saving") : t("save")} busy={busy === "save"} disabled={busy !== null || name.trim() === "" || email.trim() === "" || (emailChanged && password === "")}
                    onPress={() => void act({ name: "save", send, done: t("updated"), failed: t("updateFailed") })} />
            </View>
        </Sheet>
    );
}
