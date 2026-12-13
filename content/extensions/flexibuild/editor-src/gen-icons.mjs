// Generates src/icons.generated.js from lucide (ISC) — only the curated icons below are bundled.
import fs from 'node:fs';
import path from 'node:path';
const dir = 'node_modules/lucide/dist/esm/icons';
const names = `
activity alarm-clock align-center align-justify align-left align-right anchor aperture archive arrow-big-right arrow-down arrow-down-right arrow-left arrow-right arrow-up arrow-up-right at-sign award
badge-check badge-percent banknote battery bell bike bluetooth bold book book-open bookmark box boxes briefcase brush bug building building-2 bus
cake calculator calendar calendar-check camera car carrot chart-pie check chevron-down chevron-left chevron-right chevron-up chevrons-right circle circle-dot clipboard clock cloud code codepen coffee cog columns-2 columns-3 compass contact copy credit-card crown cpu
database diamond dollar-sign download dribbble droplet dumbbell
egg euro eye eye-off
facebook factory feather figma file file-text film filter fingerprint flag flame flask-conical flower-2 folder footprints frame
gamepad-2 gauge gem gift github gitlab glasses globe graduation-cap grid-3x3 grip-vertical
hammer hand hand-heart handshake hard-drive hash headphones heart heart-handshake hexagon history hotel hourglass
image images inbox infinity info instagram italic
key keyboard
lamp landmark languages laptop layers layout-grid layout-list layout-template leaf library life-buoy lightbulb link link-2 linkedin list list-checks list-ordered loader lock log-in log-out
mail map map-pin maximize medal megaphone menu message-circle message-square mic minus monitor moon mountain mouse-pointer-click move music
navigation newspaper
package palette panel-left panel-right paperclip pause pen-tool pencil percent phone phone-call piggy-bank pin pizza plane play plug plus pointer power presentation printer puzzle
quote
radio receipt recycle redo-2 refresh-cw repeat rocket rotate-ccw rss ruler
save scale scissors search send server settings settings-2 share-2 shield shield-check ship shirt shopping-bag shopping-basket shopping-cart shrink signal slack sliders-horizontal smartphone smile sparkles speaker square square-stack star store sun sunrise
table tablet tag tags target tent terminal thumbs-up ticket timer toggle-right trash-2 tree-pine trending-up trophy truck tv twitch twitter type
umbrella underline undo-2 upload user user-check user-plus users utensils
video volume-2
wallet watch waves wifi wind wine wrench
x youtube zap zoom-in braces triangle-alert
app-window arrow-up-from-line badge-dollar-sign blocks chart-bar chart-column chart-pie circle-check circle-help circle-play circle-plus circle-x clipboard-paste component copy-plus corner-left-up ellipsis ellipsis-vertical external-link gallery-horizontal grip heading house layout-dashboard list-tree lock-open log-in maximize-2 minimize-2 monitor-smartphone mouse-pointer-2 move-vertical paintbrush panel-bottom panel-left panel-top pen-line rectangle-horizontal separator-horizontal square-check square-dashed square-mouse-pointer square-pen tally-5 text text-cursor-input timer-reset wand wand-sparkles unlink gallery-horizontal-end newspaper tags list-ordered layers user-round arrow-left-right
`.trim().split(/\s+/);
const out = {};
const missing = [];
for (const n of names) {
  const f = path.join(dir, n + '.js');
  if (!fs.existsSync(f)) { missing.push(n); continue; }
  const src = fs.readFileSync(f, 'utf8');
  const m = src.match(/const \w+ = (\[[\s\S]*?\]);\n\nexport/);
  const arr = new Function('defaultAttributes', 'return ' + m[1])({});
  const children = arr[2].map(([tag, attrs]) => '<' + tag + Object.entries(attrs).map(([k, v]) => ` ${k}="${v}"`).join('') + '/>').join('');
  out[n] = children;
}
fs.writeFileSync('src/icons.generated.js', '/* Icons from Lucide (https://lucide.dev) — ISC License, Copyright (c) Lucide Contributors. */\nexport default ' + JSON.stringify(out) + ';\n');
console.log('icons', Object.keys(out).length, 'missing', missing.join(' '));
