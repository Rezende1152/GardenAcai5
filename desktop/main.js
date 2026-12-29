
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

function addLog(text) {
  phpOutput = (phpOutput + String(text)).slice(-12000);
}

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

function requestPage(url) {
  return new Promise((resolve, reject) => {
    const req = http.get(url, res => {
      let body = '';
      res.setEncoding('utf8');
      res.on('data', chunk => { body += chunk; });
      res.on('end', () => resolve({
        status: res.statusCode || 0,
        body
      }));
    });

    req.setTimeout(2500, () => {
      req.destroy(new Error('Tempo esgotado ao consultar o servidor PHP.'));
    });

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

      throw new Error(
        `O servidor respondeu HTTP ${result.status}, mas não entregou a página esperada.\n${result.body.slice(0, 2500)}`
      );
    } catch (error) {
      lastError = error;
      await new Promise(resolve => setTimeout(resolve, 250));
    }
  }

  throw new Error(
    `${lastError ? lastError.message : 'O servidor PHP não respondeu.'}\n\nSaída do PHP:\n${phpOutput || '(nenhuma mensagem recebida)'}`
  );
}

function showStartupError(error) {
  if (!mainWindow || mainWindow.isDestroyed()) return;

  const details = String(error && error.stack ? error.stack : error);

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
  <main style="background:white;padding:32px;border-radius:16px;max-width:850px;width:85%;box-shadow:0 8px 30px #0002">
  <h2>Não foi possível iniciar o Garden Açaí</h2>
  <p>O aplicativo abriu, mas o servidor interno não conseguiu carregar o sistema.</p>
  <p>Envie este erro para corrigirmos:</p>
  <pre style="white-space:pre-wrap;overflow-wrap:anywhere;background:#f3f0f5;padding:16px;border-radius:8px">${safe}</pre>
  </main>
  </body>
  </html>`;

  mainWindow.loadURL(
    'data:text/html;charset=utf-8,' + encodeURIComponent(html)
  );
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
      if (kitchenWindow && !kitchenWindow.isDestroyed()) {
        kitchenWindow.showInactive();
      }

      if (mainWindow && !mainWindow.isDestroyed()) {
        mainWindow.focus();
      }
    })
    .catch(error => {
      dialog.showErrorBox(
        'Garden Açaí',
        `Falha ao abrir o painel da cozinha: ${error.message}`
      );
    });

  kitchenWindow.on('closed', () => {
    kitchenWindow = null;
  });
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
    focusable: true,
    webPreferences: {
      contextIsolation: true,
      nodeIntegration: false,
      sandbox: false,
      preload: path.join(__dirname, 'preload.js')
    }
  });

  mainWindow.webContents.on(
    'did-fail-load',
    (_event, code, description, url) => {
      showStartupError(
        `Falha ao carregar a página.\nCódigo: ${code}\nDescrição: ${description}\nURL: ${url}\n\nSaída do PHP:\n${phpOutput || '(nenhuma mensagem recebida)'}`
      );
    }
  );

  try {
    if (!fs.existsSync(phpExe)) {
      throw new Error(
        `PHP não encontrado em:\n${phpExe}\n\nConfira se a pasta desktop/php foi incluída no instalador.`
      );
    }

    if (!fs.existsSync(indexFile)) {
      throw new Error(
        `index.php não encontrado em:\n${indexFile}\n\nConfira se a pasta GardenAcai-PHP foi incluída como recurso do aplicativo.`
      );
    }

    fs.mkdirSync(dataDir, { recursive: true });

    const port = await freePort();

    phpProcess = spawn(
      phpExe,
      ['-S', `127.0.0.1:${port}`, '-t', appDir],
      {
        cwd: appDir,
        windowsHide: true,
        env: {
          ...process.env,
          GARDEN_DATA_DIR: dataDir
        }
      }
    );

    phpProcess.stdout.on('data', data => {
      addLog(data.toString());
    });

    phpProcess.stderr.on('data', data => {
      addLog(data.toString());
    });

    phpProcess.on('error', error => {
      addLog(`\nERRO AO EXECUTAR PHP: ${error.message}\n`);
    });

    phpProcess.on('exit', (code, signal) => {
      addLog(`\nPHP ENCERRADO. Código: ${code}; sinal: ${signal}\n`);
    });

    serverUrl = `http://127.0.0.1:${port}/`;

    const response = await waitForServer(serverUrl);

    if (
      !response.body.toLowerCase().includes('garden açaí') &&
      !response.body.toLowerCase().includes('garden acai')
    ) {
      throw new Error(
        `O servidor respondeu, mas a página não parece ser o Garden Açaí. HTTP ${response.status}.\nResposta recebida:\n${response.body.slice(0, 2500)}\n\nSaída do PHP:\n${phpOutput || '(nenhuma mensagem recebida)'}`
      );
    }

    ipcMain.removeHandler('garden:print');

    ipcMain.handle('garden:print', event => {
      return new Promise((resolve, reject) => {
        const win = BrowserWindow.fromWebContents(event.sender);

        if (!win || win.isDestroyed()) {
          return reject(
            new Error('Janela de impressão indisponível.')
          );
        }

        win.webContents.print(
          {
            silent: false,
            printBackground: true
          },
          (success, failureReason) => {
            if (success) resolve(true);
            else if (failureReason) reject(new Error(failureReason));
            else resolve(false);
          }
        );
      });
    });

    mainWindow.webContents
      .setVisualZoomLevelLimits(0, 0)
      .catch(() => {});

    mainWindow.webContents.setZoomFactor(1);

    mainWindow.webContents.on('before-input-event', (event, input) => {
      if (
        input.control &&
        (
          input.key === '+' ||
          input.key === '=' ||
          input.key === '-' ||
          input.key === '0'
        )
      ) {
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

  mainWindow.on('closed', () => {
    mainWindow = null;
  });
}

app.whenReady()
  .then(createWindow)
  .catch(error => {
    dialog.showErrorBox('Garden Açaí', error.message);
  });

app.on('activate', () => {
  if (BrowserWindow.getAllWindows().length === 0) {
    createWindow().catch(error => {
      dialog.showErrorBox('Garden Açaí', error.message);
    });
  }
});

app.on('window-all-closed', () => {
  if (phpProcess) phpProcess.kill();

  if (process.platform !== 'darwin') {
    app.quit();
  }
});

app.on('before-quit', () => {
  if (phpProcess) phpProcess.kill();
});
