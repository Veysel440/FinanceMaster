// Hermes (telefondaki JavaScript motoru) belgelerinde Intl.PluralRules yok; çoğul metinler
// ona dayanır. Her dosya yalnızca eksikse kurar.
import "@formatjs/intl-getcanonicallocales/polyfill.js";
import "@formatjs/intl-locale/polyfill.js";
import "@formatjs/intl-pluralrules/polyfill.js";
import "@formatjs/intl-pluralrules/locale-data/en.js";
import "@formatjs/intl-pluralrules/locale-data/tr.js";
