const path = require("node:path");
const { getDefaultConfig } = require("expo/metro-config");

const config = getDefaultConfig(__dirname);

// Dil dosyaları ve kuruş hesabı Next.js istemcisiyle ortaktır (@shared/*); kopyası tutulmaz.
config.watchFolders.push(path.join(__dirname, "../finance-master-frontend/src"));
config.resolver.nodeModulesPaths = [path.join(__dirname, "node_modules")];

module.exports = config;
