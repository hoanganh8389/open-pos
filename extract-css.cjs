const fs = require('fs');

const phpFile = 'd:/xampp/htdocs/duanpos/wp-content/plugins/tgs_pos/templates/front/pos-layout-tailwind.php';
const cssFile = 'd:/xampp/htdocs/duanpos/tgs-pos-react/src/assets/css/pos-inline.css';

const content = fs.readFileSync(phpFile, 'utf8');
const regex = /<style[^>]*>([\s\S]*?)<\/style>/gi;

let match;
let allCss = '';

while ((match = regex.exec(content)) !== null) {
    allCss += match[1] + '\n\n';
}

fs.writeFileSync(cssFile, allCss);
console.log('CSS extracted successfully. Length:', allCss.length);
