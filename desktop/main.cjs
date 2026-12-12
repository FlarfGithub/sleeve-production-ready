const { app, BrowserWindow, Menu, dialog, shell } = require('electron');
const path = require('node:path');
const { pathToFileURL } = require('node:url');

const demo = pathToFileURL(path.join(__dirname, '../dist-desktop/index.html'));
const workspace = new URL('http://127.0.0.1:8000/workspace');
const mediaWorkspace = new URL('http://127.0.0.1:8010/workspace');
const workspaceOrigins = new Set([workspace.origin, mediaWorkspace.origin]);

function createWindow() {
  const window = new BrowserWindow({
    title: 'Sleeve Studio',
    width: 1280,
    height: 850,
    webPreferences: {
      nodeIntegration: false,
      contextIsolation: true,
      sandbox: true,
    },
  });

  function openExternal(url) {
    if (url.protocol !== 'https:' && url.protocol !== 'http:') return;
    void shell.openExternal(url.href).catch(() => {
      if (!window.isDestroyed()) dialog.showErrorBox('Could not open link', 'The system browser could not be opened.');
    });
  }

  window.webContents.on('will-navigate', (event, destination) => {
    const url = new URL(destination);
    if (workspaceOrigins.has(url.origin) || (url.protocol === 'file:' && url.pathname === demo.pathname && !url.host)) return;
    event.preventDefault();
    openExternal(url);
  });

  window.webContents.on('will-redirect', (event, destination, _isInPlace, isMainFrame) => {
    if (isMainFrame && !workspaceOrigins.has(new URL(destination).origin)) event.preventDefault();
  });

  window.webContents.setWindowOpenHandler(({ url: destination }) => {
    openExternal(new URL(destination));
    return { action: 'deny' };
  });

  function showDemo() {
    void window.loadURL(demo.href).catch((error) => {
      if (error.code !== 'ERR_ABORTED' && !window.isDestroyed()) {
        dialog.showErrorBox('Could not open Sleeve Studio', 'The offline demo build is missing or could not be loaded.');
      }
    });
  }

  async function showWorkspace(url) {
    try {
      await window.loadURL(url.href);
    } catch (error) {
      if (error.code === 'ERR_ABORTED' || window.isDestroyed()) return;
      void dialog.showMessageBox(window, {
        type: 'error',
        message: 'Could not open the local workspace',
        detail: `Check that Laravel is running at ${url.origin}.`,
      });
      showDemo();
    }
  }

  Menu.setApplicationMenu(Menu.buildFromTemplate([
    ...(process.platform === 'darwin' ? [{ role: 'appMenu' }] : []),
    {
      label: 'Sleeve',
      submenu: [
        { label: 'Offline Demo', click: showDemo },
        { label: 'Local Workspace (8000)', click: () => void showWorkspace(workspace) },
        { label: 'Local Workspace (8010)', click: () => void showWorkspace(mediaWorkspace) },
        { type: 'separator' },
        { role: 'quit' },
      ],
    },
    { role: 'editMenu' },
    { role: 'viewMenu' },
  ]));

  showDemo();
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
