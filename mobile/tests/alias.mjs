// tsconfig.json'daki @/* ve @shared/* yollarını Node'a öğretir.
import { registerHooks } from "node:module";

const roots = { "@/": new URL("../src/", import.meta.url), "@shared/": new URL("../../finance-master-frontend/src/", import.meta.url) };

registerHooks({
    resolve(specifier, context, next) {
        const alias = Object.keys(roots).find((a) => specifier.startsWith(a));
        return next(alias ? new URL(specifier.slice(alias.length), roots[alias]).href : specifier, context);
    },
});
