import fs from 'fs';
import { parse } from 'csv-parse';
import path from 'path';

const inputFilePath = path.resolve('duanpos (1).csv');

let parserLine = 0;
let phase = 'scanning';
let ledgerHeader = [];
let itemHeader = [];

let ledgers = {}; // id -> status
let skuStock = {}; // sku -> qty

fs.createReadStream(inputFilePath, { encoding: 'utf8' })
  .pipe(parse({
    delimiter: ',',
    quote: '"',
    relax_quotes: true,
    relax_column_count: true,
    skip_empty_lines: true
  }))
  .on('data', (row) => {
    parserLine++;
    
    if (row[0] === 'local_ledger_id' && row.includes('local_ledger_approver_status')) {
      phase = 'ledger';
      ledgerHeader = row;
      return;
    }
    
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
          
          if (sku && sku !== 'NULL' && status === '1') {
            if (!skuStock[sku]) skuStock[sku] = 0;
            
            if (type === 1 || type === 3 || type === 21) {
              skuStock[sku] += qty;
            } else if (type === 2) {
              skuStock[sku] -= qty;
            }
          }
        }
      }
    }
  })
  .on('end', () => {
    console.log(`Finished processing.`);
    
    const targetSkus = ['100861007', '100861008', '100861007B', '100861008B', '100861009'];
    for (const sku of targetSkus) {
      console.log(`Stock for ${sku}: ${skuStock[sku] || 0}`);
    }
    
    // Total unique SKUs with stock
    const uniqueSkus = Object.keys(skuStock).filter(sku => skuStock[sku] !== 0);
    console.log(`\nTotal SKUs with non-zero stock: ${uniqueSkus.length}`);
  });
