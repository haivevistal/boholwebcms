/*! FlexiBuild — Copyright (c) 2026 BoholwebWP (https://boholwebwp.com). MIT License. */
import React from 'react';
import { createRoot } from 'react-dom/client';
import App from './ui/App.jsx';
import * as S from './store.js';
import { isPro } from './pro.js';
import { Hook } from './hooks.js';
import { registerElement, unregisterElement, addServerElements, getDefs, makeNode } from './elements/index.js';
import { registerControl } from './ui/controls.jsx';
import { registerIcon, iconSvg } from './icons.js';
import { renderTree } from './render.js';
import { compileCss } from './design.js';
import * as utils from './utils.js';
import { api } from './api.js';
import { save } from './save.js';
import { canvas } from './ui/Canvas.jsx';

// Public API for extensions (print your script after the editor with the
// `flexibuild:editor:footer` event or the `flexibuild:editor:scripts` modifier).
window.FlexiBuild = {
  version: (window.FLX_CONFIG || {}).version,
  isPro,
  Hook,
  React,
  registerElement,
  unregisterElement,
  registerControl,
  registerIcon,
  iconSvg,
  makeNode,
  getElements: getDefs,
  render: renderTree,
  compileCss,
  utils,
  api,
  save,
  store: { get: S.getState, set: S.setState, subscribe: S.subscribe, select: S.select, insert: S.insert, update: S.updateNode, remove: S.remove, toast: S.toast },
  canvas,
};

function boot() {
  const cfg = window.FLX_CONFIG;
  const el = document.getElementById('flx-app');
  if (!cfg || !el) return;
  addServerElements(cfg.elements);
  Hook.trigger('editor:init', window.FlexiBuild);
  S.initStore(cfg);
  createRoot(el).render(<App />);
}

if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', boot);
else setTimeout(boot, 0);
