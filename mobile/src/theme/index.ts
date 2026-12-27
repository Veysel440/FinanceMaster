import { useColorScheme } from "react-native";
import { COLORS } from "./colors";

export type Colors = { [K in keyof (typeof COLORS)["light"]]: string };

/** Telefonun açık/koyu ayarına göre renkler. */
export function useColors(): Colors {
    return useColorScheme() === "dark" ? COLORS.dark : COLORS.light;
}

export const FONTS = {
    text: "PublicSans_400Regular",
    strong: "PublicSans_600SemiBold",
    serif: "SourceSerif4_600SemiBold",
} as const;
