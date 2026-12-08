/*!
 * BoholwebCMS — BoholwebAI. Copyright (c) 2026 BoholwebWP. Licensed under the MIT License. https://boholwebcms.com
 */

/**
 * Called from admin.jsx once window.CMS exists: registers Configuration → BoholwebAI and mounts the floating chat
 * outside the Inertia tree, so it survives page visits.
 */
import React from 'react';
import { createRoot } from 'react-dom/client';
import BoholwebAiChat from './BoholwebAiChat';
import AiSettingsScreen from './AiSettingsScreen';

export function installBoholwebAi(CMS) {
    CMS.registerAdminComponent('boholwebai/Settings', AiSettingsScreen);
    CMS.Hook.on('admin:ready', () => {
        if (document.getElementById('bwai-chat-root')) return;
        const el = document.createElement('div');
        el.id = 'bwai-chat-root';
        document.body.appendChild(el);
        createRoot(el).render(<BoholwebAiChat />);
    }, { owner: 'boholwebai' });
}

export { BoholwebAiChat, AiSettingsScreen };
