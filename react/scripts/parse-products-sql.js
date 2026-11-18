import fs from 'fs';
import path from 'path';

const sqlPath = path.resolve('duanpos.sql');
const outputPath = path.resolve('src/data/dbProducts.json');

const fullContent = fs.readFileSync(sqlPath, 'utf8');

const regex = /INSERT INTO `wp_global_product_name` \([^)]+\) VALUES\s*([\s\S]*?);/g;
let match;
const products = [];

while ((match = regex.exec(fullContent)) !== null) {
  const valuesStr = match[1];
  let inString = false;
  let escapeNext = false;
  let currentTuple = '';
  let inTuple = false;
  let depth = 0;

  for (let j = 0; j < valuesStr.length; j++) {
    const char = valuesStr[j];
    
    if (escapeNext) {
      currentTuple += char;
      escapeNext = false;
      continue;
    }
    
    if (char === '\\') {
      currentTuple += char;
      escapeNext = true;
      continue;
    }
    
    if (char === "'") {
      inString = !inString;
      currentTuple += char;
      continue;
    }
    
    if (!inString) {
      if (char === '(') {
        if (depth === 0) {
          inTuple = true;
          currentTuple = '';
        } else {
          currentTuple += char;
        }
        depth++;
      } else if (char === ')') {
        depth--;
        if (depth === 0) {
          inTuple = false;
          // Parse currentTuple
          const fields = [];
          let currField = '';
          let inFieldString = false;
          let fieldEscape = false;
          
          for (let k = 0; k < currentTuple.length; k++) {
            const c = currentTuple[k];
            if (fieldEscape) {
              currField += c;
              fieldEscape = false;
              continue;
            }
            if (c === '\\') {
              currField += c;
              fieldEscape = true;
              continue;
            }
            if (c === "'") {
              inFieldString = !inFieldString;
              continue;
            }
            if (c === ',' && !inFieldString) {
              fields.push(currField.trim());
              currField = '';
            } else {
              currField += c;
            }
          }
          fields.push(currField.trim());
          
          if (fields.length >= 23) {
            products.push({
              id: fields[0],
              name: fields[4],
              sku: fields[21] === 'NULL' ? '' : fields[21],
              unitName: fields[22] === 'NULL' ? 'Cái' : fields[22],
              retailPrice: parseFloat(fields[18]) || 0,
              stock: 100
            });
          }
        } else {
          currentTuple += char;
        }
      } else if (char === ',' && depth === 0) {
        // separator
      } else {
        if (inTuple) currentTuple += char;
      }
    } else {
      currentTuple += char;
    }
  }
}

fs.writeFileSync(outputPath, JSON.stringify(products, null, 2));
console.log(`Extracted ${products.length} products to dbProducts.json`);
