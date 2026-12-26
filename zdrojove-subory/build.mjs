import { build } from 'esbuild';
await build({entryPoints:['entry.tsx'],bundle:true,minify:true,format:'iife',target:'es2022',define:{'process.env.NODE_ENV':'"production"'},outfile:'../denniky/assets/app.js'});
