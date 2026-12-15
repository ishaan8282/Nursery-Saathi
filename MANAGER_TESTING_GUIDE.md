# Manager testing guide (Hinglish)

Yeh guide nursery manager/owner ke liye hai. Isse phone par bhi step by step follow kar sakte hain.

## Test shuru karne se pehle

- Manager email aur password super admin se lein. Super admin credentials manager ke saath share na karein.
- Live website par real stock use ho sakta hai. Test ke liye alag `TEST` naam ka item aur apna test customer/phone use karein.
- Booking ko **Delivered** mark karne se stock permanently kam hota hai. Is status ko real booking ke liye hi use karein; test ke liye alag stock rakhein.
- Website: <https://nursery-saathi.onrender.com>

## 1. Manager login karein

1. Website par `/login` kholein.
2. Manager ka email aur password enter karke sign in karein.
3. Login ke baad manager workspace khulna chahiye. **Stock & rates** pehla section hota hai.
4. Sidebar/menu mein yeh sections hone chahiye: **Stock & rates, Varieties, Customers, Bookings, Sales reports**.
5. Mobile par menu aur buttons tap karne mein aasaan hone chahiye; section badalte waqt browser page full reload nahi hona chahiye.

## 2. Variety check ya add karein

1. **Varieties** section kholein.
2. Search mein variety ka naam likhein, jaise `Fuji` ya `Fuyu`.
3. **Enabled in your nursery** dikhe to variety use kar sakte hain.
4. **Disabled in your nursery** ho to **Enable variety** dabayein. Jo variety nursery mein available nahi hai, use **Disable variety** rakhein.
5. List mein variety na mile to **+ Add variety** dabayein.
6. **Fruit type** select karein. Naya fruit ho to **+ Add new fruit type** choose karke fruit name likhein.
7. **Variety name** bharein, jaise `Test Fuji`, phir **Save variety** karein.
8. Success message aaye aur variety list mein dikhni chahiye.

> Nursery mein variety enable hona aur uska stock item active hona alag settings hain. Public page par item tabhi dikhega jab nursery, variety aur item active hon aur available stock zero se zyada ho.

## 3. Plant ya budwood ka stock aur rate add karein

1. **Stock & rates** kholein aur **+ Add stock item** dabayein.
2. **Variety** select karein. Agar list mein nahi hai to **Varieties** section mein add/enable karke wapas aayein.
3. Item ka type chunein:
   - **Plant:** `From age` bharein; ek hi age ho to `To age` khaali chhodein. Example: 1-year plant.
   - **Budwood stick:** optional `Sticks per bundle` aur `Available months` bharein.
4. **Price per plant/stick (₹)** aur **Stock** bharein.
5. Public listing ke liye photo optional hai. JPG, PNG ya WebP, maximum 2 MB.
6. **Add stock item** dabayein. Save hone ke baad item `Your stock items` mein dikhega.
7. Stock list mein price, stock, reserved aur available quantity check karein. `Available = Stock − Reserved`.
8. Public par dikhana ho to item **Active** hona chahiye. **Hide** karne par public page se chhup jayega; **Show** se wapas dikh sakta hai.

### Stock check ka chhota test

Test item ke liye stock `10` rakhein. Koi booking confirm hone se pehle available `10` hona chahiye. Confirmed booking ki quantity `2` ho to reserved `2` aur available `8` dikhna chahiye. Delivery par stock `8` aur reserved `0` ho jana chahiye.

## 4. Customer dhoondhein ya add karein

Booking ke waqt customer ko uske phone ya naam se search karein.

- Customer mil jaaye to uska naam select karein. Naya duplicate customer na banayein.
- Nahi mile to **+ New customer** dabayein, naam aur phone bharein, phir **Save and select customer** karein.
- Aadhaar optional hai. Test ke liye asli Aadhaar enter na karein.

## 5. Phone order ki booking banayein

1. **Bookings** section kholein aur **+ New booking** dabayein.
2. Customer ko phone/naam se search karke select karein, ya **+ New customer** se add karein.
3. Booking date aur optional expected delivery date bharein.
4. Item select karein. Dropdown mein item ke saath **available stock** aur rate dikhega.
5. Quantity enter karein. Available se zyada quantity par warning aani chahiye aur booking save nahi honi chahiye.
6. Zaroorat ho to **+ Add another item** dabayein. Estimate check karein.
7. **Save booking** dabayein. Success par booking status `new` hoga.

### Booking status aur stock ka expected result

| Action | Booking status | Stock par asar |
| --- | --- | --- |
| Save booking | `new` | Abhi reservation nahi hoti |
| **Confirm & reserve** | `confirmed` | Quantity reserve; available stock kam |
| **Mark delivered** | `delivered` | Reserved aur real stock dono se quantity deduct |
| **Cancel booking** | `cancelled` | Confirmed booking ki reservation release |

Confirmation, delivery aur cancellation se pehle dialog aana chahiye. Ek hi booking ko galti se baar-baar action na karein.

## 6. Payment record karein

1. Booking card par **Record payment** dabayein.
2. Received amount, date aur payment method bharein. Optional reference/notes add kar sakte hain.
3. **Save payment** karein.
4. Booking card par `Paid` badhna aur `Due` ghatna chahiye. Multiple partial payments record ki ja sakti hain; due se zyada payment accept nahi honi chahiye.

## 7. Sales report dekhein aur export karein

1. **Sales reports** section kholein.
2. **From** aur **To** dates choose karke **Show report** dabayein.
3. In values ko check karein:
   - **Bookings:** selected period ki bookings.
   - **Delivered sales:** delivered bookings ka total.
   - **Payments received:** selected period mein record hui payments.
   - **Pending dues:** unpaid amount.
   - **Top-selling items:** delivered quantity aur sales amount.
   - **Bookings per month:** booking date ke hisaab se count.
   - **Customer-wise delivered sales:** customer, phone, items, quantity, rate, paid aur due.
   - **Low stock:** 5 ya usse kam available stock wale items.
4. CSV chahiye to **Export CSV** dabayein. Export selected date range ke delivered sales deta hai.
5. CSV mein customer phone ho sakta hai; use public group/chat mein share na karein.

> `new` booking banana revenue nahi hota. Delivered sales report mein booking tab aati hai jab use **Delivered** mark kiya gaya ho. Payment received ki date report range ke andar honi chahiye.

## 8. Buyer ko public page par kya dikhana hai

1. Nursery ka public URL super admin se lein, ya agar slug pata ho to usse URL banayein. Link ka format:

   ```text
   https://nursery-saathi.onrender.com/n/{nursery-slug}
   ```

2. Link ko phone ke Incognito/private tab mein khol kar buyer ki tarah check karein.
3. Buyer ko active aur available items, fruit type, variety, plant age ya budwood, price, optional photo, bundle price/months (agar set kiye hon), nursery address aur phone dikhna chahiye.
4. Buyer **Plants** aur **Budwood** tabs, fruit filters, search aur pagination use kar sakta hai. Phone button se nursery ko call kar sakta hai.
5. Buyer ko exact stock count ya reserved quantity nahi dikhni chahiye.
6. Public page par cart, online booking ya online payment nahi hai. Buyer phone par nursery se order confirm karta hai; manager booking ko app mein record karta hai.

### Public page par item kab nahi dikhega?

- Nursery inactive ho.
- Variety nursery ke liye disabled ho ya global variety inactive ho.
- Stock item hidden/inactive ho.
- Available stock `0` ho (chahe total stock reserved ho).
- Search/filter ke result mein item na aaye.

## 9. Mobile par final check

- Login, menu, forms aur buttons phone screen par bina horizontal scrolling ke use ho rahe hon.
- Save dabane ke baad button saving ke dauran disable ho.
- Loading, error aur empty messages samajh aa rahe hon.
- Validation error aane par entered form data bana rahe.
- Public page par item photo, price aur call button sahi dikh rahe hon.

## Test complete checklist

- [ ] Manager account se login kiya; super admin page access nahi hua.
- [ ] Variety search/enable ya new variety add ki.
- [ ] Plant aur/or budwood item ka price, stock aur optional photo save ki.
- [ ] Stock available quantity confirm ki.
- [ ] Existing customer reuse kiya ya test customer add kiya.
- [ ] New booking save ki; available se zyada quantity par booking ruki.
- [ ] Confirm/cancel/deliver ke baad reservation aur stock expected tareeke se badle.
- [ ] Payment record karke paid/due verify kiya.
- [ ] Date range report aur CSV check ki.
- [ ] Buyer ke public link par sirf active, in-stock items dikhe; stock number chhupa raha.
- [ ] Test data use kiya; live stock ko bina approval delivered mark nahi kiya.
