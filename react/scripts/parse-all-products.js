import fs from 'fs';
import path from 'path';

const sqlPath = path.resolve('duanpos.sql');
const outputPath = path.resolve('src/data/dbProducts.json');

const fullContent = fs.readFileSync(sqlPath, 'utf8');

const products = [];
let idCounter = 1;

const productBlocks = fullContent.split(/s:22:\\"global_product_name_id\\"/);

for (let i = 1; i < productBlocks.length; i++) {
  const block = productBlocks[i];
  
  // Extract Name
  const nameMatch = block.match(/s:19:\\"global_product_name\\";s:\d+:\\"([^"\\]*(?:\\.[^"\\]*)*)\\"/);
  const name = nameMatch ? nameMatch[1].replace(/\\\\/g, '\\') : '';
  
  // Extract SKU
  const skuMatch = block.match(/s:18:\\"global_product_sku\\";s:\d+:\\"([^"\\]*(?:\\.[^"\\]*)*)\\"/);
  const sku = skuMatch ? skuMatch[1].replace(/\\\\/g, '\\') : '';
  
  // Extract Price
  const priceMatch = block.match(/s:20:\\"global_product_price\\";s:\d+:\\"([^"\\]*(?:\\.[^"\\]*)*)\\"/);
  const price = priceMatch ? parseFloat(priceMatch[1]) : 0;
  
  // Extract Unit
  const unitMatch = block.match(/s:19:\\"global_product_unit\\";s:\d+:\\"([^"\\]*(?:\\.[^"\\]*)*)\\"/);
  const unitName = unitMatch ? unitMatch[1].replace(/\\\\/g, '\\') : 'Cái';

  if (name && sku) {
    products.push({
      id: idCounter++,
      name: name,
      sku: sku,
      unitName: unitName,
      retailPrice: price,
      stock: 100 // Mocking stock
    });
  }
}

// Write to JSON
fs.writeFileSync(outputPath, JSON.stringify(products, null, 2));
console.log(`Extracted ${products.length} products to dbProducts.json`);
