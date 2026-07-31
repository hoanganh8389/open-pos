import fs from 'fs';
import { parse } from 'csv-parse';
import path from 'path';

const inputFilePath = path.resolve('duanpos (1).csv');

let parserLine = 0;
let phase = 'scanning';
let ledgerItems = [];
let ledgers = {};

// We are looking for wp_local_ledger and wp_local_ledger_item tables
// Ledger columns: local_ledger_id, local_ledger_approver_status
// Item columns: local_ledger_id, local_product_sku, local_ledger_item_type, quantity

// We want to calculate stock for SKU '100861007' (Bimbosan 1 400g)
const targetSku = '100861007';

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
    
    // Check if this row is a header
    if (row[0] === 'local_ledger_id' && row.includes('local_ledger_approver_status')) {
      phase = 'ledger';
      console.log(`Found ledger header at line ${parserLine}`);
      return;
    }
    
    if (row[0] === 'local_ledger_item_id' && row.includes('local_product_sku') && row.includes('local_ledger_item_type') && row.includes('quantity')) {
      phase = 'ledger_item';
      console.log(`Found ledger_item header at line ${parserLine}`);
      return;
    }
    
    if (phase === 'ledger') {
      if (isNaN(parseInt(row[0])) && row[0] !== 'NULL') {
        phase = 'scanning';
      } else {
        const id = row[0];
        const status = row[4]; // In DB, status is often col 4, need to verify
        // Let's just store the whole row by ID
        ledgers[id] = row;
      }
    }
    
    if (phase === 'ledger_item') {
      if (isNaN(parseInt(row[0])) && row[0] !== 'NULL') {
        phase = 'scanning';
      } else {
        // Find columns: local_ledger_id(1), local_product_sku(2), local_ledger_item_type(4), quantity(5) maybe?
        // We will just print the first row to see column indexes, but for now collect if sku matches
        if (row.includes(targetSku)) {
          ledgerItems.push(row);
        }
      }
    }
  })
  .on('end', () => {
    console.log(`\nFound ${ledgerItems.length} ledger items for SKU ${targetSku}`);
    if (ledgerItems.length > 0) {
      console.log("Sample ledger item:");
      ledgerItems[0].forEach((col, idx) => console.log(`[${idx}]: ${col}`));
    }
    
    const sampleLedgerId = ledgerItems.length > 0 ? ledgerItems[0][1] : null; // guess col 1 is ledger_id
    if (sampleLedgerId && ledgers[sampleLedgerId]) {
      console.log(`\nSample ledger row for ID ${sampleLedgerId}:`);
      ledgers[sampleLedgerId].forEach((col, idx) => console.log(`[${idx}]: ${col}`));
    }
  });
