// Stand-in for career-ops set-status.mjs: records its arguments, answers like --json does.
import { writeFileSync } from 'node:fs';
const args = process.argv.slice(2);
writeFileSync('args.json', JSON.stringify(args));
const row = args[args.indexOf('--row') + 1];
console.log(JSON.stringify({ changed: true, num: Number(row), company: 'Acme', oldStatus: 'Applied', newStatus: args[args.indexOf('--row') + 2] }));
