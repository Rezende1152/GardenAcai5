
const { app, BrowserWindow, dialog, ipcMain, screen } = require('electron');
const { spawn } = require('child_process');
const net = require('net');
const path = require('path');
const fs = require('fs');
const http = require('http');

let phpProcess;
let mainWindow;
let kitchenWindow;
let serverUrl;
let phpOutput = '';

function addLog(value) {
  phpOutput = (phpOutput + String(value)).slice(-12000);
}

function freePort() {
  return new Promise((resolve, reject) => {
    const server = net.createServer();
    server.once('error', reject);
    server.listen(0, '127.0.0.1', () => {
      const port = server.address().port;
      server.close(() => resolve(port));
    });
  });
}

function requestPage(url) {
  return new Promise((resolve, reject) => {
    const req = http.get(url, res => {
      let body = '';
      res.setEncoding('utf8');
      res.on('data', chunk => body += chunk);
      res.on('end', () => resolve({
        status: res.statusCode || 0,
        body
      }));
    });
    req.setTimeout(2500, () => req.destroy(new Error('Tempo esgotado ao consultar o PHP.')));
    req.on('error', reject);
  });
}

async function waitForServer(url, tries = 80) {
  let lastError;

  for (let i = 0; i < tries; i++) {
    try {
      const result = await requestPage(url);

      if (result.status >= 200 && result.status < 400 && result.body.trim()) {
        return result;
      }

      throw new Error(`Servidor respondeu HTTP ${result.status}.\n${result.body.slice(0, 2500)}`);
    } catch (error) {
      lastError = error;
      await new Promise(resolve => setTimeout(resolve, 250));
    }
  }

  throw new Error(`${lastError?.message || 'Servidor PHP não respondeu.'}\n\nSaída do PHP:\n${phpOutput || '(nenhuma mensagem)'}`);
}

function showStartupError(error) {
  if (!mainWindow || mainWindow.isDestroyed()) return;

  const details = String(error?.stack || error);
  const safe = details.replace(/[&<>"']/g, c => ({
    '&': '&amp;',
    '<': '&lt;',
    '>': '&gt;',
    '"': '&quot;',
    "'": '&#39;'
  }[c]));

  const html = `<!doctype html>
  <html lang="pt-br">
  <meta charset="utf-8">
  <title>Erro - Garden Açaí</title>
  <body style="margin:0;background:#f4eff8;font:15px Arial;color:#24133b;display:grid;place-items:center;min-height:100vh">
  <main style="background:white;padding:32px;border-radius:16px;max-width:850px;width:85%">
  <h2>Não foi possível iniciar o Garden Açaí</h2>
  <p>O servidor interno não conseguiu carregar o sistema.</p>
  <p>Envie este erro para corrigirmos:</p>
  <pre style="white-space:pre-wrap;overflow-wrap:anywhere;background:#f3f0f5;padding:16px;border-radius:8px">${safe}</pre>
  </main></body></html>`;

  mainWindow.loadURL('data:text/html;charset=utf-8,' + encodeURIComponent(html));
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

  kitchenWindow.loadURL(`${serverUrl}?p=painel_cozinha`)
    .then(() => {
      if (kitchenWindow && !kitchenWindow.isDestroyed()) kitchenWindow.showInactive();
      if (mainWindow && !mainWindow.isDestroyed()) mainWindow.focus();
    })
    .catch(error => dialog.showErrorBox('Garden Açaí', error.message));

  kitchenWindow.on('closed', () => kitchenWindow = null);
}

async function createWindow() {
  const root = process.resourcesPath;
  const phpExe = path.join(root, 'php', 'php.exe');
  const appDir = path.join(root, 'app');
  const indexFile = path.join(appDir, 'index.php');
  const dataDir = path.join(app.getPath('userData'), 'data');

  mainWindow = new BrowserWindow({
    width: 1440,
    height: 920,
    minWidth: 1024,
    minHeight: 700,
    autoHideMenuBar: true,
    backgroundColor: '#24133b',
    icon: path.join(__dirname, 'assets', 'garden-acai.ico'),
    webPreferences: {
      contextIsolation: true,
      nodeIntegration: false,
      sandbox: false,
      preload: path.join(__dirname, 'preload.js')
    }
  });

  try {
    if (!fs.existsSync(phpExe)) {
      throw new Error(`PHP não encontrado:\n${phpExe}`);
    }

    if (!fs.existsSync(indexFile)) {
      throw new Error(`index.php não encontrado:\n${indexFile}`);
    }

    fs.mkdirSync(dataDir, { recursive: true });

    const port = await freePort();

    phpProcess = spawn(phpExe, ['-S', `127.0.0.1:${port}`, '-t', appDir], {
      cwd: appDir,
      windowsHide: true,
      env: { ...process.env, GARDEN_DATA_DIR: dataDir }
    });

    phpProcess.stdout.on('data', data => addLog(data.toString()));
    phpProcess.stderr.on('data', data => addLog(data.toString()));
    phpProcess.on('error', error => addLog(`ERRO PHP: ${error.message}`));
    phpProcess.on('exit', code => addLog(`PHP ENCERRADO. Código: ${code}`));

    serverUrl = `http://127.0.0.1:${port}/`;

    const response = await waitForServer(serverUrl);

    if (!response.body.toLowerCase().includes('garden açaí') &&
        !response.body.toLowerCase().includes('garden acai')) {
      throw new Error(`Página inesperada. HTTP ${response.status}.\n${response.body.slice(0, 2500)}\n\nPHP:\n${phpOutput}`);
    }

    ipcMain.removeHandler('garden:print');

    ipcMain.handle('garden:print', event => new Promise((resolve, reject) => {
      const win = BrowserWindow.fromWebContents(event.sender);

      if (!win || win.isDestroyed()) {
        return reject(new Error('Janela de impressão indisponível.'));
      }

      win.webContents.print({ silent: false, printBackground: true }, (success, reason) => {
        if (success) resolve(true);
        else if (reason) reject(new Error(reason));
        else resolve(false);
      });
    }));

    mainWindow.webContents.setVisualZoomLevelLimits(0, 0).catch(() => {});
    mainWindow.webContents.setZoomFactor(1);

    mainWindow.webContents.on('before-input-event', (event, input) => {
      if (input.control && ['+', '=', '-', '0'].includes(input.key)) {
        event.preventDefault();
      }
      if (input.control && input.type === 'mouseWheel') {
        event.preventDefault();
      }
    });

    await mainWindow.loadURL(serverUrl);
    mainWindow.webContents.setZoomFactor(1);
    mainWindow.focus();

    createKitchenWindow();

  } catch (error) {
    showStartupError(error);
  }

  mainWindow.on('closed', () => mainWindow = null);
}

app.whenReady().then(createWindow).catch(error => {
  dialog.showErrorBox('Garden Açaí', error.message);
});

app.on('activate', () => {
  if (BrowserWindow.getAllWindows().length === 0) createWindow();
});

app.on('window-all-closed', () => {
  if (phpProcess) phpProcess.kill();
  if (process.platform !== 'darwin') app.quit();
});

app.on('before-quit', () => {
  if (phpProcess) phpProcess.kill();
});
