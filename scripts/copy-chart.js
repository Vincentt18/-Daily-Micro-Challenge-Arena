const fs = require('fs');
const path = require('path');

const root = path.resolve(__dirname, '..');
const source = path.join(root, 'node_modules', 'chart.js', 'dist', 'chart.umd.js');
const targetDirectory = path.join(root, 'public', 'assets', 'vendor');
const target = path.join(targetDirectory, 'chart.umd.min.js');

if (!fs.existsSync(source)) {
  throw new Error('Chart.js is not installed. Run npm install before building assets.');
}

fs.mkdirSync(targetDirectory, { recursive: true });
fs.copyFileSync(source, target);
