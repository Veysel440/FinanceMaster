// Uygulama kilidi, bildirim ve mağaza sürümünün ayarları.
import { test } from "node:test";
import assert from "node:assert/strict";
import { existsSync, readdirSync, readFileSync } from "node:fs";
import { createRequire } from "node:module";
import { awayTooLong, GRACE_MS } from "../src/lock/rule.ts";

const root = new URL("../", import.meta.url);
const json = (path) => JSON.parse(readFileSync(new URL(path, root), "utf8"));

test("kilit bir dakikadan uzun ayrılıkta sorulur, saat geri alınsa da", () => {
    assert.equal(GRACE_MS, 60_000);
    assert.equal(awayTooLong(null, 5_000_000), false);
    assert.equal(awayTooLong(1_000_000, 1_059_999), false);
    assert.equal(awayTooLong(1_000_000, 1_060_000), true);
    assert.equal(awayTooLong(5_000_000, 1_000_000), true);
});

test("bildirimde sunucunun dediği kanal ve saatler uygulamadakiyle aynıdır", () => {
    const php = (path) => readFileSync(new URL(`../../${path}`, import.meta.url), "utf8");
    const channel = php("app/Jobs/SendPushNotification.php").match(/'channelId' => '(\w+)'/)[1];
    assert.match(readFileSync(new URL("src/push/device.ts", root), "utf8"), new RegExp(`setNotificationChannelAsync\\("${channel}"`));
    assert.equal(json("app.json").expo.plugins.find((p) => p[0] === "expo-notifications")[1].defaultChannel, channel);
    // Sessiz saatler ayar metninde yazar.
    const hours = ["quiet_from", "quiet_until"].map((key) => php("config/push.php").match(new RegExp(`'${key}' => (\\d+)`))[1].padStart(2, "0"));
    assert.match(json("src/messages/tr.json").push.hint, new RegExp(`${hours[0]}\\.00–${hours[1]}\\.00`));
    assert.match(json("src/messages/en.json").push.hint, new RegExp(`${hours[0]}:00 and ${hours[1]}:00`));
});

test("Face ID izninin nedeni iki dilde de yazılıdır, simgeler yerindedir", () => {
    const { expo } = json("app.json");
    assert.deepEqual(Object.keys(expo.locales).sort(), readdirSync(new URL("languages/", root)).map((f) => f.replace(".json", "")).sort());
    for (const path of Object.values(expo.locales)) assert.ok(json(path).ios.NSFaceIDUsageDescription.length > 20);
    assert.ok(existsSync(new URL(expo.plugins.find((p) => p[0] === "expo-notifications")[1].icon, root)));
});

test("uygulama kimliği iki mağazada aynıdır ve değişmez", () => {
    // İlk yüklemeden sonra değiştirilemez: başka kimlik mağazada başka bir uygulamadır.
    const { expo } = json("app.json");
    assert.equal(expo.android.package, "io.github.veysel440.financemaster");
    assert.equal(expo.ios.bundleIdentifier, expo.android.package);
});

test("dolaylı gelenler dahil bütün paketler Expo'nun denediği sürümdedir", () => {
    // Uyuşmayan yerel paket lint, test ve JavaScript paketinden geçer; Android derlemesi durur (react-native-worklets 0.15).
    // Düzeltmesi: npx expo install <paket>
    const semver = createRequire(import.meta.url)("semver");
    const expected = Object.entries(json("node_modules/expo/bundledNativeModules.json")).filter(([name]) => existsSync(new URL(`node_modules/${name}/package.json`, root)));
    assert.ok(expected.length > 20);
    assert.deepEqual(expected.filter(([name, range]) => !semver.satisfies(json(`node_modules/${name}/package.json`).version, range)), []);
});

test("derleme ayarı: proje numarası yoksa bildirim kapalı kalır, uygulama şifresiz sunucuyla derlenmez", () => {
    const build = createRequire(import.meta.url)("../app.config.js");
    const config = { name: "x", android: { allowBackup: false } };
    const with_ = (env) => {
        const before = { ...process.env };
        Object.assign(process.env, env);
        try {
            return build({ config });
        } finally {
            process.env = before;
        }
    };
    assert.deepEqual(with_({ EAS_PROJECT_ID: "", GOOGLE_SERVICES_JSON: "" }), config);
    assert.deepEqual(with_({ EAS_PROJECT_ID: "p-1", GOOGLE_SERVICES_JSON: "./g.json" }), { ...config, extra: { eas: { projectId: "p-1" } }, android: { allowBackup: false, googleServicesFile: "./g.json" } });
    for (const EXPO_PUBLIC_API_URL of ["", "http://sunucu.invalid"]) assert.throws(() => with_({ EAS_BUILD_PROFILE: "preview", EXPO_PUBLIC_API_URL }), /https/);
});
