import fs from 'fs';
import { parse } from 'csv-parse';
import path from 'path';

// Use the new CSV file the user downloaded
const inputFilePath = path.resolve('duanpos (1).csv');
const outputFilePath = path.resolve('src/data/realProducts.json');

let phase = 'scanning';
let ledgerHeader = [];
let itemHeader = [];

let ledgers = {}; // id -> status
let stockBySku = {}; // sku -> qty
let products = [];

fs.createReadStream(inputFilePath, { encoding: 'utf8' })
  .pipe(parse({
    delimiter: ',',
    quote: '"',
    relax_quotes: true,
    relax_column_count: true,
    skip_empty_lines: true
  }))
  .on('data', (row) => {
    // Detect ledger table header
    if (row[0] === 'local_ledger_id' && row.includes('local_ledger_approver_status')) {
      phase = 'ledger';
      ledgerHeader = row;
      return;
    }
    
    // Detect ledger item table header
    if (row[0] === 'local_ledger_item_id' && row.includes('local_product_sku') && row.includes('local_ledger_item_type') && row.includes('quantity')) {
      phase = 'ledger_item';
      itemHeader = row;
      return;
    }
    
    if (phase === 'ledger') {
      if (isNaN(parseInt(row[0])) && row[0] !== 'NULL') {
        phase = 'scanning';
      } else {
        const idCol = ledgerHeader.indexOf('local_ledger_id');
        const statusCol = ledgerHeader.indexOf('local_ledger_approver_status');
        if (idCol >= 0 && statusCol >= 0) {
          ledgers[row[idCol]] = row[statusCol];
        }
      }
    }
    
    if (phase === 'ledger_item') {
      if (isNaN(parseInt(row[0])) && row[0] !== 'NULL') {
        phase = 'scanning';
      } else {
        const skuCol = itemHeader.indexOf('local_product_sku');
        const typeCol = itemHeader.indexOf('local_ledger_item_type');
        const qtyCol = itemHeader.indexOf('quantity');
        const ledgerIdCol = itemHeader.indexOf('local_ledger_id');
        
        if (skuCol >= 0 && typeCol >= 0 && qtyCol >= 0 && ledgerIdCol >= 0) {
          const sku = row[skuCol];
          const type = parseInt(row[typeCol], 10);
          const qty = parseFloat(row[qtyCol]) || 0;
          const ledgerId = row[ledgerIdCol];
          const status = ledgers[ledgerId];
          
          if (sku && sku !== 'NULL' && status === '1') { // 1 = Approved
            if (!stockBySku[sku]) stockBySku[sku] = 0;
            
            // 1: Nhập (+), 2: Xuất (-), 3: Hoàn hàng (+), 21: Điều chỉnh (+)
            if (type === 1 || type === 3 || type === 21) {
              stockBySku[sku] += qty;
            } else if (type === 2) {
              stockBySku[sku] -= qty;
            }
          }
        }
      }
    }
    
    // Detect Product row (approx 32 columns, index 4 is name, 21 is sku)
    if (phase === 'scanning' || phase === 'ledger_item' || phase === 'ledger' || phase === 'after') {
      // Just check any row that looks like a product
      if (row.length >= 23) {
        const name = row[4];
        const sku = row[21];
        const unit = row[22];
        
        if (sku && name && unit && typeof sku === 'string' && sku.trim() !== '' 
            && typeof name === 'string' && name.trim() !== '' && name.length > 3
            && sku.length > 3 && unit !== 'NULL' && sku !== 'post_mime_type') {
          
          const priceStr = row[20];
          let price = 0;
          if (priceStr && priceStr !== 'NULL') {
            price = parseFloat(priceStr);
            if (isNaN(price)) price = 0;
          }
          
          products.push({
            id: row[0],
            sku: sku.trim(),
            name: name.trim(),
            unitName: unit.trim(),
            retailPrice: price,
            tax: 8, // VAT 8%
            barcode: row[24] || '',
            category: row[23] || '',
            imageUrl: row[2] || '',
            hasPromo: name.includes('KM')
          });
        }
      }
    }
  })
  .on('end', () => {
    // Deduplicate and attach calculated stock
    const uniqueProducts = [];
    const seenSkus = new Set();
    for (const p of products) {
      if (!seenSkus.has(p.sku)) {
        seenSkus.add(p.sku);
        // Attach the calculated stock, defaulting to 0
        p.stock = stockBySku[p.sku] || 0;
        uniqueProducts.push(p);
      }
    }

    fs.writeFileSync(outputFilePath, JSON.stringify(uniqueProducts, null, 2));
    
    console.log(`\nSuccessfully parsed ${uniqueProducts.length} unique products.`);
    console.log(`Found real stock for ${Object.keys(stockBySku).length} unique SKUs.`);
    
    const bimbos = uniqueProducts.filter(p => p.name.toLowerCase().includes('bimbosan'));
    console.log(`\nSample Bimbosan Stock:`);
    for (const b of bimbos.slice(0, 5)) {
      console.log(`  ${b.sku} | ${b.name} | Stock: ${b.stock} | Price: ${b.retailPrice}`);
    }
  });
