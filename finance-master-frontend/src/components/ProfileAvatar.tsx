"use client";

import { useTranslations } from "next-intl";

type ProfileAvatarProps = {
    user?: { name?: string; profile_photo_url?: string | null } | null;
    size?: number;
};

/** Fotoğraf yoksa ismin baş harflerini gösterir. */
const ProfileAvatar = ({ user, size = 64 }: ProfileAvatarProps) => {
    const t = useTranslations("common.avatar");
    const initials = (user?.name ?? "?")
        .split(" ")
        .filter(Boolean)
        .slice(0, 2)
        .map((p) => p[0]?.toLocaleUpperCase("tr"))
        .join("");

    if (user?.profile_photo_url) {
        return (
            // eslint-disable-next-line @next/next/no-img-element
            <img
                src={user.profile_photo_url}
                width={size}
                height={size}
                alt={t("photoAlt")}
                className="rounded-full object-cover"
                style={{ width: size, height: size }}
            />
        );
    }

    return (
        <span
            aria-label={t("label")}
            className="inline-flex items-center justify-center rounded-full font-serif font-semibold"
            style={{ width: size, height: size, fontSize: size / 2.6 }}
        >
            {initials}
        </span>
    );
};

export default ProfileAvatar;
