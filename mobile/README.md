# Gribouillon — apps iOS & Android

Coque native [Capacitor 9](https://capacitorjs.com) autour de https://gribouillon.fr :
l'app charge le site (`server.url` dans `capacitor.config.json`), donc **toute évolution du
site est immédiatement dans les apps**, sans republier sur les stores.

Fonctions natives (pilotées par `app/public/native.js` côté site) :

- partage natif des liens (feuille de partage iOS/Android) ;
- retour haptique en cochant une checklist ;
- liens profonds : `https://gribouillon.fr/c/…`, `/note/…`, `/dashboard` s'ouvrent dans l'app
  (Universal Links iOS / App Links Android) ;
- bouton retour Android, écran de démarrage, icônes, écran « hors ligne » (`www/offline.html`).

Le site détecte l'app via le user-agent (`GribouillonApp`) ou la classe `html.is-native-app`.

| | |
|---|---|
| Identifiant | `fr.gribouillon.app` (iOS et Android) |
| Équipe Apple | Alexis LEPOUTRE — `M664UD2M75` |
| Compte Google Play | alexis.lepoutre@gmail.com |

## Prérequis

- Node : la CLI Capacitor 9 exige Node ≥ 24 ; il est installé **localement** (`node@24` en
  devDependency), donc passer par `npm run …` suffit.
- iOS : Xcode, connecté au compte Apple (Xcode → Réglages → Comptes).
- Android : Android SDK (platform 37, build-tools 36) et **JDK 21**
  (`~/.jdks/jdk-21…` ; Android Studio récent l'embarque aussi).

```bash
cd mobile
npm install
npm run sync            # après toute modif de capacitor.config.json ou des plugins
npm run icons           # régénère icônes + splash depuis app/public/logo.svg
npm run ios             # ouvre Xcode
npm run android         # ouvre Android Studio
```

## Publier une version

Incrémenter la version : `MARKETING_VERSION` (iOS, dans Xcode) et `versionName`/`versionCode`
(Android, `android/app/build.gradle`). Le numéro de build iOS est géré automatiquement à l'upload.

### iOS → TestFlight

```bash
cd mobile/ios/App
xcodebuild -project App.xcodeproj -scheme App -configuration Release \
  -destination 'generic/platform=iOS' -archivePath build/Gribouillon.xcarchive \
  -allowProvisioningUpdates archive
xcodebuild -exportArchive -archivePath build/Gribouillon.xcarchive \
  -exportOptionsPlist ../ExportOptions.plist -exportPath build/export -allowProvisioningUpdates
```

L'export **envoie directement le build sur App Store Connect** ; il apparaît dans TestFlight
après traitement (10–30 min). Alternative : Xcode → Product → Archive → Distribute App.

### Android → Google Play

```bash
cd mobile/android
export JAVA_HOME=~/.jdks/jdk-21.0.13.1+2/Contents/Home
./gradlew bundleRelease
# → app/build/outputs/bundle/release/app-release.aab, à déposer dans la Play Console
```

**Clé d'upload** : `~/.android-keystores/gribouillon-upload.jks`, mots de passe dans
`android/keystore.properties` (non versionné). **À sauvegarder dans un coffre (1Password…)** :
sans elle, plus de mise à jour possible (récupérable via le support Google, mais long).

### Liens profonds Android

Après le premier upload, copier l'empreinte SHA-256 de la clé *App signing* (Play Console →
Intégrité de l'app) dans `ANDROID_CERT_SHA256` de `app/.env.local` sur le serveur, avec celle de
la clé d'upload, séparées par une virgule. `https://gribouillon.fr/.well-known/assetlinks.json`
se remplit automatiquement.
