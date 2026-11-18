import sellingPolicies from '../data/sellingPolicies.json';
import realProducts from '../data/realProducts.json';

const getProductBySku = (sku) => realProducts.find(p => p.sku === sku);

export const evaluatePromotions = (cartItems) => {
  const eligiblePromotions = [];
  let index = 0;

  // Group cart items by SKU for quick lookup
  const cartQtyBySku = {};
  cartItems.forEach(item => {
    cartQtyBySku[item.sku] = (cartQtyBySku[item.sku] || 0) + item.quantity;
  });

  sellingPolicies.forEach(policy => {
    if (!policy.rules) return;

    policy.rules.forEach(rule => {
      // 1. FIXED PRICE & PERCENT DISCOUNT
      if (rule.type === 'fixed_price' || rule.type === 'percent_discount') {
        const qtyInCart = cartQtyBySku[rule.sku] || 0;
        const minQty = rule.min_qty || 1;
        
        if (qtyInCart >= minQty) {
          const skuInCart = cartItems.find(i => i.sku === rule.sku);
          const product = getProductBySku(rule.sku);
          if (product && skuInCart) {
            let discountPrice = 0;
            if (rule.type === 'fixed_price') {
              discountPrice = rule.price;
            } else {
              let discountAmount = product.retailPrice * (rule.discount_percent / 100);
              if (rule.max_discount && discountAmount > rule.max_discount) {
                discountAmount = rule.max_discount;
              }
              discountPrice = product.retailPrice - discountAmount;
            }
            
            eligiblePromotions.push({
              id: `promo_${index++}`,
              policyId: policy.id,
              policyCode: policy.code,
              policyTitle: policy.title,
              type: rule.type,
              sku: product.sku,
              name: product.name,
              unit: product.unitName,
              retailPrice: product.retailPrice,
              discountPrice: discountPrice,
              giftQty: 0,
              stock: product.stock || 0,
              appliedToCartItem: skuInCart.id
            });
          }
        }
      }

      // 2. BUY X GET Y (Gifts)
      if (rule.type === 'buy_x_get_y') {
        const buyRule = rule.buy || (rule.buy_items && rule.buy_items[0]);
        if (!buyRule) return;
        
        const buySku = buyRule.sku;
        const buyQtyRequired = buyRule.qty;
        
        if (cartQtyBySku[buySku] >= buyQtyRequired) {
          const multiplier = Math.floor(cartQtyBySku[buySku] / buyQtyRequired);
          
          const getRules = rule.get ? [rule.get] : (rule.gift_options || []);
          
          getRules.forEach(getRule => {
            const getSku = getRule.sku;
            const getQty = getRule.qty * multiplier;
            const discountPercent = getRule.discount_percent !== undefined ? getRule.discount_percent : 100;
            
            const giftProduct = getProductBySku(getSku);
            if (giftProduct) {
              eligiblePromotions.push({
                id: `promo_${index++}`,
                policyId: policy.id,
                policyTitle: policy.title,
                type: rule.type,
                sku: giftProduct.sku,
                name: giftProduct.name,
                unit: giftProduct.unitName,
                retailPrice: giftProduct.retailPrice,
                discountPrice: giftProduct.retailPrice * (1 - discountPercent / 100),
                giftQty: getQty,
                stock: giftProduct.stock || 0,
                requiredBuySku: buySku
              });
            }
          });
        }
      }
    });
  });

  return eligiblePromotions;
};
