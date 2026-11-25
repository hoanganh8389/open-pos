import fs from 'fs';
import path from 'path';

const sqlPath = path.resolve('duanpos.sql');
const fullContent = fs.readFileSync(sqlPath, 'utf8');

const regex = /INSERT INTO `wp_global_selling_policy`[^]*?VALUES([^]*?);/g;
let match;
const policies = [];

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
          policies.push(currentTuple);
          inTuple = false;
        } else {
          currentTuple += char;
        }
      } else if (inTuple) {
        currentTuple += char;
      }
    } else {
       if (inTuple) currentTuple += char;
    }
  }
}

const parsedPolicies = [];

for (const tuple of policies) {
  const fields = [];
  let currentField = '';
  let inString = false;
  let escapeNext = false;
  
  for (let j = 0; j < tuple.length; j++) {
    const char = tuple[j];
    
    if (escapeNext) {
      currentField += char;
      escapeNext = false;
      continue;
    }
    if (char === '\\') {
      escapeNext = true;
      // We keep the escape for JSON parsing if it's escaping double quotes
      if (tuple[j+1] === '"') {
        currentField += '\\'; 
      }
      continue;
    }
    if (char === "'") {
      inString = !inString;
      continue;
    }
    
    if (!inString && char === ',') {
      fields.push(currentField.trim());
      currentField = '';
    } else {
      currentField += char;
    }
  }
  fields.push(currentField.trim());
  
  if (fields.length >= 6) {
    try {
      const id = fields[0];
      const code = fields[1];
      const title = fields[2];
      const type = fields[3];
      
      const cleanJson = (str) => {
        if (!str || str === 'NULL' || str === "''") return null;
        try {
          return JSON.parse(str.replace(/\\\\"/g, '"').replace(/\\"/g, '"').replace(/\\\\/g, '\\'));
        } catch (e) {
          console.error("Failed to parse JSON:", str, e.message);
          return null;
        }
      };
      
      const rules = cleanJson(fields[4]);
      const skus = cleanJson(fields[5]);
      
      parsedPolicies.push({
        id, code, title, type, rules, skus
      });
    } catch (e) {
      console.log('Error parsing tuple:', fields[0], e.message);
    }
  }
}

fs.writeFileSync(path.resolve('src/data/sellingPolicies.json'), JSON.stringify(parsedPolicies, null, 2));
console.log(`Parsed ${parsedPolicies.length} policies to src/data/sellingPolicies.json`);
