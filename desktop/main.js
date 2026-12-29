const { app, BrowserWindow, dialog, ipcMain, screen } = require('electron');
const { spawn } = require('child_process');
const net = require('net');
const path = require('path');
const fs = require('fs');

let phpProcess;
let mainWindow;
let kitchenWindow;
let serverUrl;

function freePort() {
  return new Promise((resolve, reject) => {
    const s = net.createServer();
    s.once('error', reject);
    s.listen(0, '127.0.0.1', () => {
      const p = s.address().port;
      s.close(() => resolve(p));
    });
  });
}

function waitForServer(url, tries = 80) {
  const http = require('http');
  return new Promise((resolve, reject) => {
    let n = 0;
    const tick = () => {
      const req = http.get(url, res => { res.resume(); resolve(); });
      req.setTimeout(1500, () => req.destroy());
      req.on('error', () => {
        if (++n >= tries) return reject(new Error('O servidor local não iniciou.'));
        setTimeout(tick, 250);
      });
    };
    tick();
  });
}

function createKitchenWindow() {
  const displays = screen.getAllDisplays();
  const primary = screen.getPrimaryDisplay();
  const secondary = displays.find(display => display.id !== primary.id);
  if (!secondary) return;

  kitchenWindow = new BrowserWindow({
    x: secondary.bounds.x,
    y: secondary.bounds.y,
    width: secondary.bounds.width,
    height: secondary.bounds.height,
    show: false,
    focusable: false,
    fullscreen: true,
    autoHideMenuBar: true,
    backgroundColor: '#f7f3f9',
    webPreferences: {
      contextIsolation: true,
      nodeIntegration: false,
      sandbox: false,
      preload: path.join(__dirname, 'preload.js')
    }
  });
  kitchenWindow.loadURL(`${serverUrl}?p=painel_cozinha`).then(() => {
    if (kitchenWindow && !kitchenWindow.isDestroyed()) kitchenWindow.showInactive();
    if (mainWindow && !mainWindow.isDestroyed()) mainWindow.focus();
  }).catch(error => dialog.showErrorBox('Garden Açaí', `Falha ao abrir o painel da cozinha: ${error.message}`));
  kitchenWindow.on('closed', () => { kitchenWindow = null; });
}

async function createWindow() {
  const root = process.resourcesPath;
  const phpExe = path.join(root, 'php', 'php.exe');
  const appDir = path.join(root, 'app');
  const dataDir = path.join(app.getPath('userData'), 'data');
  fs.mkdirSync(dataDir, { recursive: true });
  const port = await freePort();

  phpProcess = spawn(phpExe, ['-S', `127.0.0.1:${port}`, '-t', appDir], {
    cwd: appDir,
    windowsHide: true,
    env: { ...process.env, GARDEN_DATA_DIR: dataDir }
  });
  phpProcess.on('error', e => dialog.showErrorBox('Garden Açaí', `Falha ao iniciar o sistema: ${e.message}`));
  serverUrl = `http://127.0.0.1:${port}/`;
  await waitForServer(serverUrl);

  ipcMain.handle('garden:print', event => new Promise((resolve, reject) => {
    const win = BrowserWindow.fromWebContents(event.sender);
    if (!win || win.isDestroyed()) return reject(new Error('Janela de impressão indisponível.'));
    // Mantém o fluxo tradicional: abre a janela do Windows para escolher/confirmar a impressora.
    win.webContents.print({ silent: false, printBackground: true }, (success, failureReason) => {
      if (success) resolve(true);
      else if (failureReason) reject(new Error(failureReason));
      else resolve(false); // O usuário pode ter cancelado a janela de impressão.
    });
  }));

  mainWindow = new BrowserWindow({
    width: 1440,
    height: 920,
    minWidth: 1024,
    minHeight: 700,
    autoHideMenuBar: true,
    backgroundColor: '#24133b',
    icon: path.join(__dirname, 'assets', 'garden-acai.ico'),
    focusable: true,
    webPreferences: {
      contextIsolation: true,
      nodeIntegration: false,
      sandbox: false,
      preload: path.join(__dirname, 'preload.js')
    }
  });
  // Mantém o zoom travado em 100%: evita Ctrl +/- e zoom acidental por roda do mouse.
  mainWindow.webContents.setVisualZoomLevelLimits(0, 0).catch(() => {});
  mainWindow.webContents.setZoomFactor(1);
  mainWindow.webContents.on('before-input-event', (event, input) => {
    if (input.control && (input.key === '+' || input.key === '=' || input.key === '-' || input.key === '0')) event.preventDefault();
    if (input.control && input.type === 'mouseWheel') event.preventDefault();
  });
  mainWindow.loadURL(serverUrl);
  mainWindow.webContents.on('did-finish-load', () => {
    if (!mainWindow || mainWindow.isDestroyed()) return;
    mainWindow.webContents.setZoomFactor(1);
    mainWindow.focus();
  });
  mainWindow.on('closed', () => { mainWindow = null; });
  createKitchenWindow();
  mainWindow.focus();
}

app.whenReady().then(createWindow).catch(e => dialog.showErrorBox('Garden Açaí', e.message));
app.on('activate', () => {
  if (BrowserWindow.getAllWindows().length === 0) createWindow().catch(e => dialog.showErrorBox('Garden Açaí', e.message));
});
app.on('window-all-closed', () => {
  if (phpProcess) phpProcess.kill();
  if (process.platform !== 'darwin') app.quit();
});
app.on('before-quit', () => { if (phpProcess) phpProcess.kill(); });
