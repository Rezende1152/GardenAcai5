const { contextBridge, ipcRenderer } = require('electron');

contextBridge.exposeInMainWorld('gardenDesktop', {
  print: () => ipcRenderer.invoke('garden:print')
});
