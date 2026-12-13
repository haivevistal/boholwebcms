/*! FlexiBuild — Copyright (c) 2026 BoholwebWP (https://boholwebwp.com). MIT License. */
import React from 'react';
import { iconSvg } from '../icons.js';

export default function Icon({ name, size = 16, className = '', title }) {
  return <span className={'flxi ' + className} style={{ width: size, height: size }} title={title} aria-hidden={!title} dangerouslySetInnerHTML={{ __html: iconSvg(name) || iconSvg('square') }} />;
}

export function Btn({ icon, label, onClick, active, disabled, className = '', title, kbd, children, ...rest }) {
  return (
    <button type="button" className={`flx-btn-ui ${active ? 'is-active' : ''} ${className}`} onClick={onClick} disabled={disabled} title={title || label} aria-label={title || label} {...rest}>
      {icon && <Icon name={icon} />}
      {children ?? (label && !icon ? label : null)}
      {kbd && <kbd>{kbd}</kbd>}
    </button>
  );
}
