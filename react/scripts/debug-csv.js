import fs from 'fs';
import { parse } from 'csv-parse';
import path from 'path';

const inputFilePath = path.resolve('duanpos.csv');

// Column [19] = "8.000" for all products. Could this be the stock?
// In WP screenshot: Bimbosan 1 400g has stock 12,199 and 1 900g has stock 41
// Let's check what col[19] contains for those specific products

let parserLine = 0;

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
    
    if (row.length >= 23 && row[21] && ['100861007', '100861008', '100861009', '100861007B', '100861008B'].includes(row[21])) {
      console.log(`\n=== ${row[4]} (${row[21]}) at line ${parserLine} ===`);
      console.log(`  [0] id: ${row[0]}`);
      console.log(`  [2] image: ${row[2]}`);
      console.log(`  [11] col11: ${row[11]}`);
      console.log(`  [12] col12: ${row[12]}`);
      console.log(`  [13] col13: ${row[13]}`);
      console.log(`  [14] col14: ${row[14]}`);
      console.log(`  [18] costPrice: ${row[18]}`);
      console.log(`  [19] col19(8.000): ${row[19]}`);
      console.log(`  [20] retailPrice: ${row[20]}`);
      console.log(`  [22] unit: ${row[22]}`);
      console.log(`  [23] category: ${row[23]}`);
      console.log(`  [24] barcode: ${row[24]}`);
    }
  })
  .on('end', () => {
    console.log('\nDone');
  });
