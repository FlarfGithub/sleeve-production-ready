# Sleeve Studio native builds

Both apps open [Sleeve Studio on Laravel Cloud](https://sleeve-production-fwm9xb.laravel.cloud/) and use the existing web sign-in. An internet connection is required. The native apps have sessions separate from the browser. Use the site in the browser for downloads that require an authenticated session; the native builds do not transfer their session to the browser.

## Android

Install JDK 21, Gradle 8.13 and Android SDK Platform 36 with Build Tools 35.0.0. From the repository root:

```sh
gradle -p mobile/android :app:assembleDebug
adb install -r mobile/android/app/build/outputs/apk/debug/app-debug.apk
```

This produces a debug-signed APK for Android 8 or newer. For Google Play, configure upload signing in Android Studio and generate a signed Android App Bundle.

For the landing page, run `gradle -p mobile/android :app:assemblePrototype :app:lintPrototype`. The build uses release settings and the local debug signing key. It generates `mobile/android/app/build/outputs/apk/prototype/app-prototype.apk`. Keep the same signing key for in-place updates. The APK opens the production website in Android WebView. See [the download directory instructions](../QUICK_START.md) for deployment.

## iOS

On a Mac with Xcode and an installed iOS Simulator runtime:

```sh
brew install xcodegen
cd mobile/ios
xcodegen generate
xcodebuild -scheme SleeveStudio -sdk iphonesimulator -destination 'generic/platform=iOS Simulator' -derivedDataPath build CODE_SIGNING_ALLOWED=NO build
```

The simulator app is at `build/Build/Products/Debug-iphonesimulator/SleeveStudio.app`. For a physical iPhone or TestFlight, open `SleeveStudio.xcodeproj`, select your Apple development team under **Signing & Capabilities**, and use an app bundle ID registered to your team. Pick your iPhone to run a development build, or select **Product → Archive** for distribution.

The **Mobile builds** GitHub Actions workflow builds both the prototype APK and the iOS Simulator `.app` as downloadable artifacts. The simulator build cannot be installed on an iPhone.
