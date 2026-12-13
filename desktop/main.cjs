const { app, BrowserWindow, Menu, dialog, screen, shell } = require('electron');
const path = require('node:path');
const { pathToFileURL } = require('node:url');

const demo = pathToFileURL(path.join(__dirname, '../dist-desktop/index.html'));
const liveSite = new URL('https://sleeve-production-fwm9xb.laravel.cloud/');
const workspace = new URL('http://127.0.0.1:8000/workspace');
const mediaWorkspace = new URL('http://127.0.0.1:8010/workspace');
const sleeveOrigins = new Set([liveSite.origin, workspace.origin, mediaWorkspace.origin]);
const webPreferences = { nodeIntegration: false, contextIsolation: true, sandbox: true };

function guardNavigation(window) {
  function openExternal(url) {
    if (url.protocol !== 'https:' && url.protocol !== 'http:') return;
    void shell.openExternal(url.href).catch(() => {
      if (!window.isDestroyed()) dialog.showErrorBox('Could not open link', 'The system browser could not be opened.');
    });
  }

  window.webContents.on('will-navigate', (event) => {
    const url = new URL(event.url);
    if (sleeveOrigins.has(url.origin) || (url.protocol === 'file:' && url.pathname === demo.pathname && !url.host)) return;
    event.preventDefault();
    openExternal(url);
  });

  window.webContents.on('will-redirect', (event) => {
    if (event.isMainFrame && !sleeveOrigins.has(new URL(event.url).origin)) event.preventDefault();
  });

  window.webContents.setWindowOpenHandler(({ url: destination }) => {
    const url = new URL(destination);
    if (sleeveOrigins.has(url.origin)) {
      return { action: 'allow', overrideBrowserWindowOptions: { parent: window, webPreferences } };
    }
    openExternal(url);
    return { action: 'deny' };
  });
  window.webContents.on('did-create-window', guardNavigation);
}

function createWindow() {
  const { width, height } = screen.getPrimaryDisplay().workAreaSize;
  const window = new BrowserWindow({
    title: 'Sleeve Studio',
    width: Math.min(width, 1280),
    height: Math.min(height, 850),
    minWidth: Math.min(width, 420),
    minHeight: Math.min(height, 480),
    backgroundColor: '#10243d',
    webPreferences,
  });
  guardNavigation(window);
  const contents = window.webContents;
  contents.setUserAgent(contents.getUserAgent() + ' SleeveDesktop/' + app.getVersion());
  contents.on('did-start-loading', () => window.setProgressBar(2));
  contents.on('did-stop-loading', () => window.setProgressBar(-1));
  window.on('app-command', (event, command) => {
    if (command === 'browser-backward') contents.navigationHistory.goBack();
    if (command === 'browser-forward') contents.navigationHistory.goForward();
  });

  function showDemo() {
    void window.loadURL(demo.href).catch((error) => {
      if (error.code !== 'ERR_ABORTED' && !window.isDestroyed()) {
        dialog.showErrorBox('Could not open Sleeve Studio', 'The offline demo build is missing or could not be loaded.');
      }
    });
  }

  async function showSite(url) {
    try {
      await window.loadURL(url.href);
    } catch (error) {
      if (error.code === 'ERR_ABORTED' || window.isDestroyed()) return;
      const live = url.origin === liveSite.origin;
      void dialog.showMessageBox(window, {
        type: 'error',
        message: live ? 'Sleeve is unavailable' : 'Could not open the local workspace',
        detail: live
          ? 'Check your internet connection, then choose Sleeve > Open Sleeve to try again.'
          : `Check that Laravel is running at ${url.origin}.`,
      });
      showDemo();
    }
  }

  Menu.setApplicationMenu(Menu.buildFromTemplate([
    ...(process.platform === 'darwin' ? [{ role: 'appMenu' }] : []),
    {
      label: 'Sleeve',
      submenu: [
        { label: 'Back', accelerator: 'Alt+Left', click: () => contents.navigationHistory.goBack() },
        { label: 'Forward', accelerator: 'Alt+Right', click: () => contents.navigationHistory.goForward() },
        { type: 'separator' },
        { label: 'Open Sleeve', click: () => void showSite(liveSite) },
        { label: 'Offline Demo', click: showDemo },
        { label: 'Local Workspace (8000)', click: () => void showSite(workspace) },
        { label: 'Local Workspace (8010)', click: () => void showSite(mediaWorkspace) },
        { type: 'separator' },
        { role: 'quit' },
      ],
    },
    { role: 'editMenu' },
    { role: 'viewMenu' },
  ]));

  void showSite(liveSite);
}

app.whenReady().then(() => {
  createWindow();
  app.on('activate', () => {
    if (BrowserWindow.getAllWindows().length === 0) createWindow();
  });
});

app.on('window-all-closed', () => {
  if (process.platform !== 'darwin') app.quit();
});
