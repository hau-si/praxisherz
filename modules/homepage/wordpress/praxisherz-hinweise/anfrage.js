/* Praxisherz-Hinweise (Online-Anfrage): ML-KEM-768 (FIPS 203) und X25519 für die hybride Verschlüsselung (siehe unten, verschluesseln2).
 * Gebündelt mit esbuild (--bundle --minify --format=iife --target=es2020) aus @noble/post-quantum 0.8.0, @noble/curves 2.5.0,
 * @noble/hashes 2.5.0 von Paul Miller, MIT-Lizenz (Text in readme.txt). Stellt nur globalThis.PraxisherzPQ bereit; lädt nichts nach.
 * Einstieg: mlkemVerkapseln(ek), x25519Paar(), x25519Geheim(sk, pk). */
(()=>{var Vn=Object.defineProperty;var Xn=(t,e,r)=>e in t?Vn(t,e,{enumerable:!0,configurable:!0,writable:!0,value:r}):t[e]=r;var I=(t,e,r)=>Xn(t,typeof e!="symbol"?e+"":e,r);function Et(t){return t instanceof Uint8Array||ArrayBuffer.isView(t)&&t.constructor.name==="Uint8Array"&&"BYTES_PER_ELEMENT"in t&&t.BYTES_PER_ELEMENT===1}var yt=t=>t?`"${t}" `:"",ue=(t,e)=>Object.prototype.hasOwnProperty.call(t,e);function G(t,e=""){if(typeof t!="number")throw new TypeError(yt(e)+"expected number, got "+typeof t);if(!Number.isSafeInteger(t)||t<0)throw new RangeError(yt(e)+"expected integer >= 0, got "+t);return t}function St(t,e="outputLen"){if(G(t,e),t>=2**29)throw new RangeError(yt(e)+"expected fewer than 2^29 bytes");return t}function He(t,e=""){if(typeof t!="boolean")throw new TypeError(yt(e)+"expected boolean, got type="+typeof t);return t}function K(t,e,r=""){if(Et(t)&&(e===void 0||t.length===e))return t;e!==void 0&&G(e,"length");let n=Et(t),o=e!==void 0?` of length ${e}`:"",s=n?`length=${t.length}`:`type=${typeof t}`,c=yt(r)+"expected Uint8Array"+o+", got "+s;throw n?new RangeError(c):new TypeError(c)}var Kn=(t,e)=>{if(t===null||typeof t!="object"||Array.isArray(t)||Object.prototype.toString.call(t)!=="[object Object]")throw new TypeError(yt(e==="object"?"":e)+"expected object, got type="+typeof t)},Ze=(t,e)=>{if(Kn(t,e),ArrayBuffer.isView(t))throw new TypeError(`"${e}" expected object, got ArrayBuffer view`);if(ue(t,"__proto__"))throw new TypeError(`"${e}.__proto__" is not allowed`)};function ct(t,e=!0){if(e!==!0&&e!==!1)throw new TypeError('"checkFinished" expected boolean, got type='+typeof e);if(t.destroyed)throw new Error("hash was destroyed");if(e&&t.finished)throw new Error("digest() was already called")}function le(t,e){K(t,void 0,"output");let r=e.outputLen;if(!(t.length>=r))throw new RangeError('"output" expected length >= '+r)}function mt(t){return new Int32Array(t.buffer,t.byteOffset,Math.floor(t.byteLength/4))}function Gn(...t){for(let e=0;e<t.length;e++)t[e].fill(0)}var Bt=new Uint8Array(new Uint32Array([287454020]).buffer)[0]===68;function Wn(t){return t<<24&4278190080|t<<8&16711680|t>>>8&65280|t>>>24&255}function Qn(t){for(let e=0;e<t.length;e++)t[e]=Wn(t[e]);return t}var tt=Bt?t=>t:Qn,Ye=typeof Uint8Array.from([]).toHex=="function"&&typeof Uint8Array.fromHex=="function",Jn=Array.from({length:256},(t,e)=>e.toString(16).padStart(2,"0"));function Ot(t){if(K(t),Ye)return t.toHex();let e=[],r="";for(let n of t)e.push(Jn[n]),e.length===4096&&(r+=e.join(""),e.length=0);return r+e.join("")}function $e(t){return t>=48&&t<=57?t-48:t>=65&&t<=70?t-55:t>=97&&t<=102?t-87:void 0}function de(t){if(typeof t!="string")throw new TypeError("hex string expected, got "+typeof t);if(Ye)try{return Uint8Array.fromHex(t)}catch(o){throw o instanceof SyntaxError?new RangeError(o.message):o}let e=t.length,r=e/2;if(e%2)throw new RangeError("hex string expected, got unpadded hex of length "+e);let n=new Uint8Array(r);for(let o=0,s=0;o<r;o++,s+=2){let c=$e(t.charCodeAt(s)),i=$e(t.charCodeAt(s+1));if(c===void 0||i===void 0){let f=t[s]+t[s+1];throw new RangeError('hex string expected, got non-hex character "'+f+'" at index '+s)}n[o]=c*16+i}return n}function Ve(t,e,r="opts",n=[]){Ze(t,"defaults"),e!==void 0&&Ze(e,r);let o=Object.assign(Object.create(null),t,e);if(e===void 0)return o;let s=Object.getPrototypeOf(e);if((s===Object.prototype||s===null)&&Object.getOwnPropertyNames(e).length===Object.keys(e).length)return o;for(let c of n.concat(Object.keys(t)))if(ue(e,c))Object.prototype.propertyIsEnumerable.call(e,c)||(o[c]=e[c]);else if(c in e){for(let i=s;i!==null;i=Object.getPrototypeOf(i))if(ue(i,c)){if(i===Object.prototype)break;throw new TypeError(`"${c}" option must be an own property`)}}return o}function tr(t,e){try{return St(t.outputLen),t.update(e).digest()}catch(r){throw t.destroy(),r}}function Xe(t){let e;try{return e=new Uint8Array(St(t.outputLen)),t.digestInto(e),e}catch(r){throw e&&Gn(e),t.destroy(),r}}function Ke(t,e,r,n=!1){let o=Uint8Array.prototype,s=Object.getPrototypeOf,c=ArrayBuffer.isView,i=Object.prototype.hasOwnProperty,f=Object.getOwnPropertyDescriptor(s(o),Symbol.toStringTag).get;return Object.freeze(Object.assign((a,b)=>n&&b!==void 0||!c(a)||s(a)!==o||f.call(a)!=="Uint8Array"||i.call(a,"length")||i.call(a,"buffer")||i.call(a,"byteOffset")||i.call(a,"byteLength")||a.length>e?t(a,b):r(a,a.length),t))}function Ge(t,e,r){let n=e(void 0);return t.outputLen=n.outputLen,t.blockLen=n.blockLen,t.canXOF=n.canXOF,t.create=o=>e(o),r&&Object.assign(t,r),Object.freeze(t)}function We(t,e){return Ge((n,o)=>{let s=t(o);try{return s.update(n).digest()}catch(c){throw s.destroy(),c}},t,e)}function Qe(t,e){return Ge((n,o)=>tr(t(o),n),t,e)}function Rt(t=32){G(t,"bytesLength");let e=typeof globalThis=="object"?globalThis.crypto:null;if(typeof e?.getRandomValues!="function")throw new Error("crypto.getRandomValues must be defined");if(t>65536)throw new RangeError(`"bytesLength" expected <= 65536, got ${t}`);return e.getRandomValues(new Uint8Array(t))}var he=t=>({oid:Uint8Array.from([6,9,96,134,72,1,101,3,4,2,t])});var vt=(()=>{let t=new Int32Array(48);for(let e=0,r=1;e<24;e++)for(let n=0;n<7;n++)r=(r<<1^(r>>7)*113)&255,r&2&&(n===0?t[e]^=1:t[e+24]^=1<<(1<<n-1)-1);return t})(),tn=new Int32Array(50),g=(t,e)=>t<<e|t>>>32-e;function we(t,e){let r=tn,n,o,s,c,i,f,d,a,b,x,E,T,S,_,v,R,U,q,A,O,M,y,p,w,m,h;o=t[0]^t[10]^t[20]^t[30]^t[40],s=t[1]^t[11]^t[21]^t[31]^t[41],c=t[2]^t[12]^t[22]^t[32]^t[42],i=t[3]^t[13]^t[23]^t[33]^t[43],f=t[4]^t[14]^t[24]^t[34]^t[44],d=t[5]^t[15]^t[25]^t[35]^t[45],a=t[6]^t[16]^t[26]^t[36]^t[46],b=t[7]^t[17]^t[27]^t[37]^t[47],x=t[8]^t[18]^t[28]^t[38]^t[48],E=t[9]^t[19]^t[29]^t[39]^t[49];let k=24-e;for(let B=k&-2;B<24;B++){if(B<k)r.set(t);else{let l=t,u=r;T=g(i,1)^x,S=c^E,_=g(d,1)^o,v=f^s,R=g(b,1)^c,U=a^i,q=g(E,1)^f,A=x^d,O=g(s,1)^a,M=o^b,y=l[0]^T,p=g(l[12]^_,22),w=g(l[25]^U,22),m=g(l[37]^A,11),h=g(l[48]^O,7),n=y^p&w^vt[B],u[0]=n,o=n,n=p^~w&m,u[2]=n,c=n,n=~w^(m|h),u[4]=n,f=n,n=m^h&y,u[6]=n,a=n,n=h^(y|p),u[8]=n,x=n,y=g(l[6]^q,14),p=g(l[18]^O,10),w=g(l[21]^S,2),m=g(l[33]^v,23),h=g(l[45]^U,31),n=y^p&w,u[10]=n,o^=n,n=p^(w|m),u[12]=n,c^=n,n=w^(~m|h),u[14]=n,f^=n,n=m^h&y,u[16]=n,a^=n,n=h^(y|p),u[18]=n,x^=n,y=g(l[3]^v,1),p=g(l[14]^R,3),w=g(l[27]^A,13),m=g(l[38]^O,4),h=g(l[40]^T,9),n=y^p&w,u[20]=n,o^=n,n=p^(w|m),u[22]=n,c^=n,n=w^m&h,u[24]=n,f^=n,n=m^(h|~y),u[26]=n,a^=n,n=h^(y|p),u[28]=n,x^=n,y=g(l[9]^M,14),p=g(l[10]^T,18),w=g(l[22]^_,5),m=g(l[35]^U,8),h=g(l[46]^q,28),n=y^(p|w),u[30]=n,o^=n,n=p^w&~m,u[32]=n,c^=n,n=w^m&h,u[34]=n,f^=n,n=m^(h|y),u[36]=n,a^=n,n=h^y&p,u[38]=n,x^=n,y=g(l[4]^R,31),p=g(l[17]^A,28),w=g(l[29]^M,20),m=g(l[31]^S,21),h=g(l[42]^_,1),n=y^p&w,u[40]=n,o^=n,n=p^(w|~m),u[42]=n,c^=n,n=w^(m|h),u[44]=n,f^=n,n=m^h&y,u[46]=n,a^=n,n=h^(y|p),u[48]=n,x^=n,y=l[1]^S,p=g(l[13]^v,22),w=g(l[24]^R,21),m=g(l[36]^q,10),h=g(l[49]^M,7),n=y^p&w^vt[B+24],u[1]=n,s=n,n=p^~w&m,u[3]=n,i=n,n=~w^(m|h),u[5]=n,d=n,n=m^h&y,u[7]=n,b=n,n=h^(y|p),u[9]=n,E=n,y=g(l[7]^A,14),p=g(l[19]^M,10),w=g(l[20]^T,1),m=g(l[32]^_,22),h=g(l[44]^R,30),n=y^p&w,u[11]=n,s^=n,n=p^(w|m),u[13]=n,i^=n,n=w^(~m|h),u[15]=n,d^=n,n=m^h&y,u[17]=n,b^=n,n=h^(y|p),u[19]=n,E^=n,y=l[2]^_,p=g(l[15]^U,3),w=g(l[26]^q,12),m=g(l[39]^M,4),h=g(l[41]^S,9),n=y^p&w,u[21]=n,s^=n,n=p^(w|m),u[23]=n,i^=n,n=w^m&h,u[25]=n,d^=n,n=m^(h|~y),u[27]=n,b^=n,n=h^(y|p),u[29]=n,E^=n,y=g(l[8]^O,13),p=g(l[11]^S,18),w=g(l[23]^v,5),m=g(l[34]^R,7),h=g(l[47]^A,28),n=y^(p|w),u[31]=n,s^=n,n=p^w&~m,u[33]=n,i^=n,n=w^m&h,u[35]=n,d^=n,n=m^(h|y),u[37]=n,b^=n,n=h^y&p,u[39]=n,E^=n,y=g(l[5]^U,31),p=g(l[16]^q,27),w=g(l[28]^O,19),m=g(l[30]^T,20),h=g(l[43]^v,1),n=y^p&w,u[41]=n,s^=n,n=p^(w|~m),u[43]=n,i^=n,n=w^(m|h),u[45]=n,d^=n,n=m^h&y,u[47]=n,b^=n,n=h^(y|p),u[49]=n,E^=n}B++;{let l=r,u=t;T=g(i,1)^x,S=c^E,_=g(d,1)^o,v=f^s,R=g(b,1)^c,U=a^i,q=g(E,1)^f,A=x^d,O=g(s,1)^a,M=o^b,y=l[0]^T,p=g(l[12]^_,22),w=g(l[25]^U,22),m=g(l[37]^A,11),h=g(l[48]^O,7),n=y^p&w^vt[B],u[0]=n,o=n,n=p^~w&m,u[2]=n,c=n,n=~w^(m|h),u[4]=n,f=n,n=m^h&y,u[6]=n,a=n,n=h^(y|p),u[8]=n,x=n,y=g(l[6]^q,14),p=g(l[18]^O,10),w=g(l[21]^S,2),m=g(l[33]^v,23),h=g(l[45]^U,31),n=y^p&w,u[10]=n,o^=n,n=p^(w|m),u[12]=n,c^=n,n=w^(~m|h),u[14]=n,f^=n,n=m^h&y,u[16]=n,a^=n,n=h^(y|p),u[18]=n,x^=n,y=g(l[3]^v,1),p=g(l[14]^R,3),w=g(l[27]^A,13),m=g(l[38]^O,4),h=g(l[40]^T,9),n=y^p&w,u[20]=n,o^=n,n=p^(w|m),u[22]=n,c^=n,n=w^m&h,u[24]=n,f^=n,n=m^(h|~y),u[26]=n,a^=n,n=h^(y|p),u[28]=n,x^=n,y=g(l[9]^M,14),p=g(l[10]^T,18),w=g(l[22]^_,5),m=g(l[35]^U,8),h=g(l[46]^q,28),n=y^(p|w),u[30]=n,o^=n,n=p^w&~m,u[32]=n,c^=n,n=w^m&h,u[34]=n,f^=n,n=m^(h|y),u[36]=n,a^=n,n=h^y&p,u[38]=n,x^=n,y=g(l[4]^R,31),p=g(l[17]^A,28),w=g(l[29]^M,20),m=g(l[31]^S,21),h=g(l[42]^_,1),n=y^p&w,u[40]=n,o^=n,n=p^(w|~m),u[42]=n,c^=n,n=w^(m|h),u[44]=n,f^=n,n=m^h&y,u[46]=n,a^=n,n=h^(y|p),u[48]=n,x^=n,y=l[1]^S,p=g(l[13]^v,22),w=g(l[24]^R,21),m=g(l[36]^q,10),h=g(l[49]^M,7),n=y^p&w^vt[B+24],u[1]=n,s=n,n=p^~w&m,u[3]=n,i=n,n=~w^(m|h),u[5]=n,d=n,n=m^h&y,u[7]=n,b=n,n=h^(y|p),u[9]=n,E=n,y=g(l[7]^A,14),p=g(l[19]^M,10),w=g(l[20]^T,1),m=g(l[32]^_,22),h=g(l[44]^R,30),n=y^p&w,u[11]=n,s^=n,n=p^(w|m),u[13]=n,i^=n,n=w^(~m|h),u[15]=n,d^=n,n=m^h&y,u[17]=n,b^=n,n=h^(y|p),u[19]=n,E^=n,y=l[2]^_,p=g(l[15]^U,3),w=g(l[26]^q,12),m=g(l[39]^M,4),h=g(l[41]^S,9),n=y^p&w,u[21]=n,s^=n,n=p^(w|m),u[23]=n,i^=n,n=w^m&h,u[25]=n,d^=n,n=m^(h|~y),u[27]=n,b^=n,n=h^(y|p),u[29]=n,E^=n,y=g(l[8]^O,13),p=g(l[11]^S,18),w=g(l[23]^v,5),m=g(l[34]^R,7),h=g(l[47]^A,28),n=y^(p|w),u[31]=n,s^=n,n=p^w&~m,u[33]=n,i^=n,n=w^m&h,u[35]=n,d^=n,n=m^(h|y),u[37]=n,b^=n,n=h^y&p,u[39]=n,E^=n,y=g(l[5]^U,31),p=g(l[16]^q,27),w=g(l[28]^O,19),m=g(l[30]^T,20),h=g(l[43]^v,1),n=y^p&w,u[41]=n,s^=n,n=p^(w|~m),u[43]=n,i^=n,n=w^(m|h),u[45]=n,d^=n,n=m^h&y,u[47]=n,b^=n,n=h^(y|p),u[49]=n,E^=n}}}function kt(t){let e=(t^t>>>1)&572662306;return t^=e^e<<1,e=(t^t>>>2)&202116108,t^=e^e<<2,e=(t^t>>>4)&15728880,t^=e^e<<4,e=(t^t>>>8)&65280,t^e^e<<8}function Je(t){let e=(t^t>>>8)&65280;return t^=e^e<<8,e=(t^t>>>4)&15728880,t^=e^e<<4,e=(t^t>>>2)&202116108,t^=e^e<<2,e=(t^t>>>1)&572662306,t^e^e<<1}function be(t,e){for(let r=0;r<e;r+=2){let n=kt(t[r]),o=kt(t[r+1]);t[r]=n&65535|o<<16,t[r+1]=n>>>16|o&4294901760}}function ge(t,e){for(let r=0;r<e;r+=2){let n=t[r],o=t[r+1];t[r]=Je(n&65535|o<<16),t[r+1]=Je(n>>>16|o&4294901760)}}function wt(t){t[2]=~t[2],t[3]=~t[3],t[14]=~t[14],t[15]=~t[15],t[16]=~t[16],t[17]=~t[17],t[28]=~t[28],t[29]=~t[29],t[34]=~t[34],t[35]=~t[35],t[44]=~t[44],t[45]=~t[45]}function xe(){for(let t=0;t<50;t++)tn[t]=0}function Ee(t,e){be(t,50),wt(t),we(t,e),wt(t),ge(t,50),xe()}function en(t,e,r,n,o,s){be(t,50),wt(t);for(let c=0;c<n;c++,r+=o){for(let i=0;i<o;i+=2){let f=kt(e[r+i]),d=kt(e[r+i+1]);t[i]^=f&65535|d<<16,t[i+1]^=f>>>16|d&4294901760}we(t,s)}wt(t),ge(t,50),xe()}var er=Uint8Array.prototype.set,pe=t=>{if(G(t,"rounds"),t<1||t>24)throw new Error('"rounds" expected integer 1..24')};function nn(t,e=24){if(!(t instanceof Uint32Array))throw new TypeError('"s" expected Uint32Array(50), got type='+typeof t);if(t.length!==50)throw new RangeError('"s" expected Uint32Array(50), got length='+t.length);pe(e),Ee(mt(t),e)}var ye=class t{constructor(e,r,n,o=!1,s=24){I(this,"state");I(this,"pos",0);I(this,"posOut",0);I(this,"finished",!1);I(this,"state32");I(this,"stateI32");I(this,"stateI32Src");I(this,"destroyed",!1);I(this,"blockLen");I(this,"suffix");I(this,"outputLen");I(this,"canXOF");I(this,"enableXOF",!1);I(this,"rounds");if(G(e,"blockLen"),G(r,"suffix"),G(s,"rounds"),He(o,"enableXOF"),this.blockLen=e,this.suffix=r,this.outputLen=n,this.enableXOF=o,this.canXOF=o,this.rounds=s,G(n,"outputLen"),!(0<e&&e<200))throw new Error('"blockLen" must be 1..199');let c=new ArrayBuffer(200);this.state=new Uint8Array(c),this.state32=this.stateI32Src=new Uint32Array(c),this.stateI32=new Int32Array(c)}clone(){return this._cloneInto()}keccak(){let{state32:e,rounds:r}=this;this.stateI32Src!==e&&(this.stateI32=mt(e),this.stateI32Src=e),pe(r),tt(e),Ee(this.stateI32,r),tt(e),this.posOut=0,this.pos=0}update(e){ct(this),K(e);let{blockLen:r,state:n,state32:o}=this,s=e.length,c=r%4===0&&e.byteOffset%4===0,i=r>>>2,f=c&&s>=r?mt(e):void 0,d=Bt&&r%8===0&&this.keccak===t.prototype.keccak;for(let a=0;a<s;){if(f!==void 0&&this.pos===0&&a%4===0&&s-a>=r){this.stateI32Src!==o&&(this.stateI32=mt(o),this.stateI32Src=o);let x=this.stateI32,E=Math.floor((s-a)/r);if(d&&E>=2){pe(this.rounds),en(x,f,a/4,E,i,this.rounds),a+=E*r,this.posOut=0;continue}for(let T=0,S=a/4;T<i;T++)x[T]^=f[S+T];a+=r,this.pos=r,this.keccak();continue}let b=Math.min(r-this.pos,s-a);for(let x=0;x<b;x++)n[this.pos++]^=e[a++];this.pos===r&&this.keccak()}return this}finish(){if(this.finished)return;this.finished=!0;let{state:e,suffix:r,pos:n,blockLen:o}=this;e[n]^=r,(r&128)!==0&&n===o-1&&this.keccak(),e[o-1]^=128,this.keccak()}writeInto(e,r){ct(this,!1),K(e),this.finish();let n=this.state,{blockLen:o}=this;for(let s=0,c=r??e.length;s<c;){this.posOut>=o&&this.keccak();let i=Math.min(o-this.posOut,c-s);er.call(e,n.subarray(this.posOut,this.posOut+i),s),this.posOut+=i,s+=i}return e}xofInto(e){if(!this.enableXOF)throw new Error("XOF is not enabled");return this.writeInto(e)}xof(e){return this.xofInto(new Uint8Array(St(e,"bytes")))}digestInto(e){if(le(e,this),this.finished)throw new Error("digest() was already called");this.writeInto(e,this.outputLen),this.destroy()}digest(){return ct(this),Xe(this)}destroy(){this.destroyed=!0,this.state.fill(0)}_cloneInto(e){let{blockLen:r,suffix:n,outputLen:o,rounds:s,enableXOF:c}=this;return e||(e=new t(r,n,o,c,s)),e.blockLen=r,e.state32.set(this.state32),e.pos=this.pos,e.posOut=this.posOut,e.finished=this.finished,e.rounds=s,e.suffix=n,e.outputLen=o,e.enableXOF=c,e.canXOF=this.canXOF,e.destroyed=this.destroyed,e}};function nr(t,e,r,n,o,s,c,i){for(let b=0;b<e;b++)s[b]=t[b];s[e]^=r;let f=(e>>>3)+1<<1,d=e>=n-8;d&&(s[n-1]^=128),tt(c),be(i,f),d||(i[(n>>>2)-1]=-2147483648),wt(i),we(i,24),wt(i),ge(i,o+7>>>3<<1),tt(c),xe();let a=new Uint8Array(o);for(let b=0;b<o;b++)a[b]=s[b];return a}var me=class t{constructor(e,r,n){I(this,"state");I(this,"pos",0);I(this,"posOut",0);I(this,"finished",!1);I(this,"state32");I(this,"stateI32");I(this,"destroyed",!1);I(this,"blockLen");I(this,"suffix");I(this,"outputLen");I(this,"canXOF",!1);this.blockLen=e,this.suffix=r,this.outputLen=n;let o=new ArrayBuffer(200);this.state=new Uint8Array(o),this.state32=new Uint32Array(o),this.stateI32=new Int32Array(o)}clone(){return this._cloneInto()}keccak(){let{state32:e}=this;tt(e),Ee(this.stateI32,24),tt(e),this.posOut=0,this.pos=0}update(e){ct(this),K(e);let{blockLen:r,state:n,stateI32:o}=this,s=e.length,c=r>>>2,i=e.byteOffset%4===0&&s>=r?mt(e):void 0;for(let f=0;f<s;){if(i!==void 0&&this.pos===0&&f%4===0&&s-f>=r){let a=Math.floor((s-f)/r);if(Bt&&a>=2){en(o,i,f/4,a,c,24),f+=a*r,this.posOut=0;continue}for(let b=0,x=f/4;b<c;b++)o[b]^=i[x+b];f+=r,this.keccak();continue}let d=Math.min(r-this.pos,s-f);for(let a=0;a<d;a++)n[this.pos++]^=e[f++];this.pos===r&&this.keccak()}return this}digestInto(e){ct(this),le(e,this),this.finished=!0;let{state:r,suffix:n,pos:o,blockLen:s,outputLen:c}=this;r[o]^=n,r[s-1]^=128,this.keccak();for(let i=0;i<c;i++)e[i]=r[i];this.destroy()}digest(){ct(this);let e=new Uint8Array(this.outputLen);return this.digestInto(e),e}destroy(){this.destroyed=!0,this.state.fill(0)}_cloneInto(e){let{blockLen:r,suffix:n,outputLen:o}=this;return e||(e=new t(r,n,o)),e.blockLen=r,e.state32.set(this.state32),e.pos=this.pos,e.posOut=this.posOut,e.finished=this.finished,e.suffix=n,e.outputLen=o,e.destroyed=this.destroyed,e}},rr=(t,e,r,n)=>{let o=We(()=>new me(e,t,r),n),s=new ArrayBuffer(200),c=new Uint8Array(s),i=new Uint32Array(s),f=new Int32Array(s),d=!1,a=(b,x)=>{let E=!d,T=E?s:new ArrayBuffer(200),S=E?c:new Uint8Array(T),_=E?i:new Uint32Array(T),v=E?f:new Int32Array(T);E&&(d=!0);try{return nr(b,x,t,e,r,S,_,v)}finally{for(let R=0;R<50;R++)v[R]=0;E&&(d=!1)}};return Ke(o,e-1,a)};var Mt=rr(6,136,32,he(8));var or=(t,e,r,n={})=>Qe((o={})=>(o=Ve({},o,"opts",["dkLen"]),new ye(e,t,o.dkLen===void 0?r:o.dkLen,!0)),n);var Be=or(31,136,32,he(12));var J=K;var jt=Rt;function Lt(t,e){if(t=K(t),e=K(e),t.length!==e.length)return!1;let r=0;for(let n=0;n<t.length;n++)r|=t[n]^e[n];return r===0}function ft(t){return new Uint8Array(K(t))}var N=256,j=3329,sr=1664,cr=3303,fr=17,Y=-3327,rn=512,ar=Object.freeze({512:Object.freeze({N,Q:j,K:2,ETA1:3,ETA2:2,du:10,dv:4,RBGstrength:128}),768:Object.freeze({N,Q:j,K:3,ETA1:2,ETA2:2,du:10,dv:4,RBGstrength:192}),1024:Object.freeze({N,Q:j,K:4,ETA1:2,ETA2:2,du:11,dv:5,RBGstrength:256})}),zt=(()=>{let t=i=>{let f=(i%j+j)%j;return f>sr?f-j:f},e=new Uint16Array(128),r=1;for(let i=0;i<128;i++)e[i]=r,r=r*fr%j;let n=new Int16Array(128),o=0;for(let i=0;i<128;i++){let f=0;for(let a=0,b=i;a<7;a++,b>>=1)f=f<<1|b&1;let d=e[f];i===1&&(o=d),n[i]=t(d*65536)}let s=new Int16Array(128);for(let i=0;i<128;i++){let f=n[64+(i>>1)];s[i]=i&1?-f:f}let c=t(o*cr*65536);return{zetasMont:n,gammasMont:s,z1fMont:c}})();function Nt(t,e){let{zetasMont:r}=zt,n=0;for(let o=128;o>=8;o>>=2){let s=o>>1,c=o<<1;for(let i=0;i<N;i+=c){let f=r[++n],d=n<<1,a=r[d],b=r[d+1];for(let x=e+i,E=e+i+s;x<E;x++){let T=x+s,S=x+o,_=S+s,v=t[x],R=t[T],U=t[S],q=t[_],A=Math.imul(U,f),O=A-Math.imul(Math.imul(A,Y)<<16>>16,j)>>16,M=Math.imul(q,f),y=M-Math.imul(Math.imul(M,Y)<<16>>16,j)>>16,p=v+O|0,w=v-O|0,m=R+y|0,h=R-y|0,k=Math.imul(m,a),B=k-Math.imul(Math.imul(k,Y)<<16>>16,j)>>16,l=Math.imul(h,b),u=l-Math.imul(Math.imul(l,Y)<<16>>16,j)>>16;t[x]=p+B|0,t[T]=p-B|0,t[S]=w+u|0,t[_]=w-u|0}}n+=N/o}for(let o=0;o<N;o+=4){let s=r[++n],c=e+o,i=t[c],f=t[c+2],d=Math.imul(f,s),a=d-Math.imul(Math.imul(d,Y)<<16>>16,j)>>16;t[c]=i+a|0,t[c+2]=i-a|0;let b=t[c+1],x=t[c+3],E=Math.imul(x,s),T=E-Math.imul(Math.imul(E,Y)<<16>>16,j)>>16;t[c+1]=b+T|0,t[c+3]=b-T|0}}function Oe(t,e){let{zetasMont:r,z1fMont:n}=zt,o=127;for(let i=0;i<N;i+=4){let f=r[o--],d=e+i,a=t[d],b=t[d+2],x=b-a|0,E=Math.imul(x,f);t[d]=a+b|0,t[d+2]=E-Math.imul(Math.imul(E,Y)<<16>>16,j)>>16;let T=t[d+1],S=t[d+3],_=S-T|0,v=Math.imul(_,f);t[d+1]=T+S|0,t[d+3]=v-Math.imul(Math.imul(v,Y)<<16>>16,j)>>16}for(let i=4;i<=16;i<<=2){let f=i<<1,d=i<<2;for(let a=0,b=128/i-1;a<N;a+=d,b--){let x=b<<1,E=x+1,T=r[E],S=r[x],_=r[b];for(let v=e+a,R=e+a+i;v<R;v++){let U=v+i,q=v+f,A=q+i,O=t[v],M=t[U],y=t[q],p=t[A],w=O+M|0,m=M-O|0,h=Math.imul(m,T),k=h-Math.imul(Math.imul(h,Y)<<16>>16,j)>>16,B=y+p|0,l=p-y|0,u=Math.imul(l,S),F=u-Math.imul(Math.imul(u,Y)<<16>>16,j)>>16;t[v]=w+B|0;let z=B-w|0,L=Math.imul(z,_);t[q]=L-Math.imul(Math.imul(L,Y)<<16>>16,j)>>16,t[U]=k+F|0;let D=F-k|0,Z=Math.imul(D,_);t[A]=Z-Math.imul(Math.imul(Z,Y)<<16>>16,j)>>16}}}let s=r[3],c=r[2];for(let i=e,f=e+64;i<f;i++){let d=i+64,a=i+128,b=i+192,x=t[i],E=t[d],T=t[a],S=t[b],_=x+E|0,v=E-x|0,R=Math.imul(v,s),U=R-Math.imul(Math.imul(R,Y)<<16>>16,j)>>16,q=T+S|0,A=S-T|0,O=Math.imul(A,c),M=O-Math.imul(Math.imul(O,Y)<<16>>16,j)>>16,y=_+q|0,p=Math.imul(y,rn);t[i]=p-Math.imul(Math.imul(p,Y)<<16>>16,j)>>16;let w=q-_|0,m=Math.imul(w,n);t[a]=m-Math.imul(Math.imul(m,Y)<<16>>16,j)>>16;let h=U+M|0,k=Math.imul(h,rn);t[d]=k-Math.imul(Math.imul(k,Y)<<16>>16,j)>>16;let B=M-U|0,l=Math.imul(B,n);t[b]=l-Math.imul(Math.imul(l,Y)<<16>>16,j)>>16}}function on(t,e,r,n){for(let o=0;o<128;o++){let s=n+(o<<1),c=e+o*3,i=r[s],f=r[s+1];t[c]=i,t[c+1]=i>>8|f<<4,t[c+2]=f>>4}}function sn(t,e,r,n){for(let o=0;o<128;o++){let s=e+(o<<1),c=n+o*3,i=r[c],f=r[c+1],d=r[c+2],a=(i|(f&15)<<8)-j,b=(f>>4|d<<4)-j;t[s]=a+(a>>31&j),t[s+1]=b+(b>>31&j)}}function cn(t,e,r,n,o){for(let s=0;s<128;s++){let c=e+(s<<1),i=n+s*3,f=r[i],d=r[i+1],a=r[i+2],b=f|(d&15)<<8,x=d>>4|a<<4;if(b>=j||x>=j)throw new Error(`ML-KEM.${o}: wrong publicKey modulus`);t[c]=b,t[c+1]=x}}function ur(t,e,r){for(let n=0;n<32;n++){let o=n<<3,s=e+n,c=(r[o]-833^r[o]-2497)>>>31,i=(r[o+1]-833^r[o+1]-2497)>>>31,f=(r[o+2]-833^r[o+2]-2497)>>>31,d=(r[o+3]-833^r[o+3]-2497)>>>31,a=(r[o+4]-833^r[o+4]-2497)>>>31,b=(r[o+5]-833^r[o+5]-2497)>>>31,x=(r[o+6]-833^r[o+6]-2497)>>>31,E=(r[o+7]-833^r[o+7]-2497)>>>31;t[s]=c|i<<1|f<<2|d<<3|a<<4|b<<5|x<<6|E<<7}}function lr(t,e,r){for(let n=0;n<32;n++){let o=n<<3,s=r+n,c=e[s];t[o]=-(c&1)&1665,t[o+1]=-(c>>1&1)&1665,t[o+2]=-(c>>2&1)&1665,t[o+3]=-(c>>3&1)&1665,t[o+4]=-(c>>4&1)&1665,t[o+5]=-(c>>5&1)&1665,t[o+6]=-(c>>6&1)&1665,t[o+7]=-(c>>7)&1665}}function dr(t,e,r){for(let n=0;n<128;n++){let o=n<<1,s=e+n,c=Math.imul(r[o],1260)+131068>>>18&15,i=Math.imul(r[o+1],1260)+131068>>>18&15;t[s]=c|i<<4}}function hr(t,e,r){for(let n=0;n<128;n++){let o=n<<1,s=r+n,c=e[s];t[o]=Math.imul(c&15,j)+8>>>4,t[o+1]=Math.imul(c>>4,j)+8>>>4}}function Ut(t){let e=(t<<10)+1664,r=Math.imul(e>>7,20158)>>19;return r+(3328-(e-Math.imul(r,j))>>>31)&1023}function pr(t,e,r){for(let n=0;n<64;n++){let o=n<<2,s=e+n*5,c=Ut(r[o]),i=Ut(r[o+1]),f=Ut(r[o+2]),d=Ut(r[o+3]);t[s]=c,t[s+1]=c>>8|i<<2,t[s+2]=i>>6|f<<4,t[s+3]=f>>4|d<<6,t[s+4]=d>>2}}function yr(t,e,r){for(let n=0;n<64;n++){let o=n<<2,s=r+n*5,c=e[s],i=e[s+1],f=e[s+2],d=e[s+3],a=e[s+4];t[o]=Math.imul(c|(i&3)<<8,j)+512>>>10,t[o+1]=Math.imul(i>>2|(f&15)<<6,j)+512>>>10,t[o+2]=Math.imul(f>>4|(d&63)<<4,j)+512>>>10,t[o+3]=Math.imul(d>>6|a<<2,j)+512>>>10}}function qt(t){let e=Math.imul(t,20159)+33554432>>26,r=t-Math.imul(e,j)|0;return r+(r>>31&j)|0}function Ft(t){let e=Math.imul(t>>14,20159)+2048>>12,r=t-Math.imul(e,j)|0,n=Math.imul(r,20159)+33554432>>26;return r-Math.imul(n,j)|0}function mr(t){let e=Ft(t);return e+(e>>31&j)|0}function wr(t,e,r,n,o){let{gammasMont:s}=zt;for(let c=0;c<128;c++){let i=c<<1,f=e[r+i],d=e[r+i+1],a=n[o+i],b=n[o+i+1],x=Math.imul(d,b),E=x-Math.imul(Math.imul(x,Y)<<16>>16,j)>>16;t[i]=t[i]+Math.imul(f,a)+Math.imul(E,s[c])|0,t[i+1]=t[i+1]+Math.imul(f,b)+Math.imul(d,a)|0}}function fn(t,e,r){let{gammasMont:n}=zt;for(let o=0;o<r;o++){let s=o*N,c=o*128;for(let i=0;i<128;i++){let f=Math.imul(t[s+(i<<1)+1],n[i]);e[c+i]=f-Math.imul(Math.imul(f,Y)<<16>>16,j)>>16}}}function an(t,e,r,n,o,s){for(let c=0;c<128;c++){let i=c<<1,f=e[i],d=e[i+1],a=r[n+i],b=r[n+i+1];t[i]=t[i]+Math.imul(f,a)+Math.imul(d,o[s+c])|0,t[i+1]=t[i+1]+Math.imul(f,b)+Math.imul(d,a)|0}}function un(t,e,r,n,o,s){for(let c=0;c<128;c++){let i=c<<1,f=0,d=0;for(let a=0;a<s;a++){let b=r+a*N+i,x=a*N+i,E=e[b],T=e[b+1],S=n[x],_=n[x+1];f=f+Math.imul(E,S)+Math.imul(T,o[a*128+c])|0,d=d+Math.imul(E,_)+Math.imul(T,S)|0}t[i]=Ft(f),t[i+1]=Ft(d)}}function ln(t){for(let e=0;e<N;e++)t[e]=Ft(t[e])}function bt(){let t=new Uint8Array(200);return{b:t,w:new Uint32Array(t.buffer)}}function Pt(t){tt(t.w),nn(t.w),tt(t.w)}function br(t,e,r,n){let{b:o}=t;o.fill(0),o.set(e,0),o[32]=r,o[33]=6,o[71]=128,Pt(t),n.set(o.subarray(0,64))}function Dt(t,e,r,n){let{b:o}=t;o.fill(0),o.set(e,0),o.set(r,32),o[64]=6,o[71]=128,Pt(t),n.set(o.subarray(0,64))}function Me(t,e,r,n,o,s){let{b:c}=t;c.fill(0),c.set(n,0),c[32]=o,c[33]=s,c[34]=31,c[167]=128;let i=0;for(;i<N;){Pt(t);let f=0;for(;f<168&&i<N-1;f+=3){let d=c[f],a=c[f+1],b=c[f+2],x=d|(a&15)<<8,E=a>>4|b<<4;e[r+i]=x,i+=x-j>>>31,e[r+i]=E,i+=E-j>>>31}for(;f<168&&i<N;f+=3){let d=c[f],a=c[f+1],b=c[f+2],x=d|(a&15)<<8;if(x<j){e[r+i++]=x;break}let E=a>>4|b<<4;E<j&&(e[r+i++]=E)}}}function gr(t,e,r){for(let n=0;n<32;n++){let o=n<<2,s=e+(n<<3),c=r[o]|r[o+1]<<8|r[o+2]<<16|r[o+3]<<24,i=(c&1431655765)+(c>>>1&1431655765);t[s]=(i&3)-(i>>>2&3),t[s+1]=(i>>>4&3)-(i>>>6&3),t[s+2]=(i>>>8&3)-(i>>>10&3),t[s+3]=(i>>>12&3)-(i>>>14&3),t[s+4]=(i>>>16&3)-(i>>>18&3),t[s+5]=(i>>>20&3)-(i>>>22&3),t[s+6]=(i>>>24&3)-(i>>>26&3),t[s+7]=(i>>>28&3)-(i>>>30&3)}}function Ae(t,e,r,n,o){let{b:s}=t;s.fill(0),s.set(n,0),s[32]=o,s[33]=31,s[135]=128,Pt(t),gr(e,r,s)}function dn(t,e,r,n){let o=0;for(let i=0;i<t.length;i++)o|=t[i]^e[i];let s=o-1>>31&255,c=new Uint8Array(32);for(let i=0;i<32;i++)c[i]=n[i]^s&(r[i]^n[i]);return c}function xr(t,e){let{K:r,ETA1:n,du:o,dv:s}=t,{cPackU:c,uDecompU:i,cPackV:f,uDecompV:d,cbd1:a}=e,b=384*r,x=b+32,E=2*b+96,T=32*o,S=32*s,_=r*T+S,v=32,R=64,U=(O,M,y,p,w,m)=>{let h=new Int32Array(r*N),k=new Int32Array(r*128),B=new Int32Array(N),l=new Int32Array(N),u=M===null?new Int32Array(N):null,F=n===3?new Uint8Array(192):void 0;try{for(let L=0;L<r;L++)a(m,h,L*N,w,L,F),Nt(h,L*N);fn(h,k,r);let z=new Uint8Array(_);for(let L=0;L<r;L++){if(M!==null)un(B,M,L*r*N,h,k,r);else{B.fill(0);for(let D=0;D<r;D++)Me(m,u,0,y,L,D),an(B,u,h,D*N,k,D*128);ln(B)}Oe(B,0),Ae(m,l,0,w,r+L);for(let D=0;D<N;D++)B[D]=qt(B[D]+l[D]|0);c(z,L*T,B)}un(B,O,0,h,k,r),Oe(B,0),Ae(m,l,0,w,2*r);for(let L=0;L<N;L++)B[L]=B[L]+l[L]|0;lr(l,p,0);for(let L=0;L<N;L++)B[L]=qt(B[L]+l[L]|0);return f(z,r*T,B),z}finally{h.fill(0),k.fill(0),B.fill(0),l.fill(0),u!==null&&u.fill(0),F!==void 0&&F.fill(0)}},q=(O,M)=>{let y=new Int32Array(N),p=new Int32Array(N),w=new Int32Array(N);try{for(let h=0;h<r;h++)i(p,O,h*T),Nt(p,0),sn(w,0,M,h*384),wr(y,w,0,p,0);ln(y),Oe(y,0),d(p,O,r*T);for(let h=0;h<N;h++)p[h]=qt(p[h]-y[h]|0);let m=new Uint8Array(v);return ur(m,0,p),m}finally{y.fill(0),p.fill(0),w.fill(0)}},A=Object.freeze({secretKey:E,publicKey:x,cipherText:_,seed:R,msg:v,msgRand:v});return Object.freeze({info:Object.freeze({type:"ml-kem"}),lengths:A,keygen:O=>{let M=O===void 0,y=M?jt(R):O,p=bt(),w=new Uint8Array(64),m=new Int32Array(r*N),h=new Int32Array(r*128),k=new Int32Array(N),B=new Int32Array(N),l=new Int32Array(N),u=n===3?new Uint8Array(192):void 0,F;try{J(y,R,"seed"),br(p,y.subarray(0,32),r,w);let z=w.subarray(0,32),L=w.subarray(32,64),D=new Uint8Array(x),Z=new Uint8Array(E);for(let C=0;C<r;C++){a(p,m,C*N,L,C,u),Nt(m,C*N);let P=C*N;for(let ot=0;ot<N;ot++)m[P+ot]=qt(m[P+ot]);on(Z,C*384,m,P)}fn(m,h,r);for(let C=0;C<r;C++){a(p,k,0,L,r+C,u),Nt(k,0),l.fill(0);for(let P=0;P<r;P++)Me(p,B,0,z,P,C),an(l,B,m,P*N,h,P*128);for(let P=0;P<N;P++)l[P]=mr(l[P]+k[P]|0);on(D,C*384,l,0)}return D.set(z,b),F=Mt(D),Z.set(D,b),Z.set(F,b+x),Z.set(y.subarray(32,64),E-32),{publicKey:D,secretKey:Z}}finally{p.b.fill(0),w.fill(0),m.fill(0),h.fill(0),k.fill(0),B.fill(0),l.fill(0),u!==void 0&&u.fill(0),F!==void 0&&F.fill(0),M&&y.fill(0)}},getPublicKey:O=>(J(O,E,"secretKey"),Uint8Array.from(O.subarray(b,b+x))),encapsulate:(O,M)=>{let y=M===void 0,p=y?jt(v):M,w=bt(),m=new Uint8Array(64),h=new Int32Array(r*N);try{O=ft(J(O,x,"publicKey")),J(p,v,"message");for(let B=0;B<r;B++)cn(h,B*N,O,B*384,"encapsulate");return Dt(w,p,Mt(O),m),{cipherText:U(h,null,O.subarray(b),p,m.subarray(32,64),w),sharedSecret:ft(m.subarray(0,32))}}finally{w.b.fill(0),m.fill(0),h.fill(0),y&&p.fill(0)}},decapsulate:(O,M)=>{J(M,E,"secretKey"),O=ft(J(O,_,"cipherText"));let y=M.subarray(b,b+x),p=M.subarray(b+x,E-32);if(!Lt(Mt(y),p))throw new Error("invalid secretKey: hash check failed");let w=M.subarray(E-32,E),m=bt(),h=new Uint8Array(64),k=new Int32Array(r*N),B,l,u;try{B=q(O,M),Dt(m,B,p,h);for(let F=0;F<r;F++)sn(k,F*N,y,F*384);return l=U(k,null,y.subarray(b),B,h.subarray(32,64),m),u=Be.create({dkLen:32}).update(w).update(O).digest(),dn(O,l,h.subarray(0,32),u)}finally{m.b.fill(0),h.fill(0),k.fill(0),B!==void 0&&B.fill(0),l!==void 0&&l.fill(0),u!==void 0&&u.fill(0)}},prepare:O=>{J(O,x,"publicKey");let M=ft(O),y=new Int32Array(r*N);for(let B=0;B<r;B++)cn(y,B*N,M,B*384,"prepare");let p=Mt(M),w=new Int32Array(r*r*N),m=M.subarray(b),h=bt();try{for(let B=0;B<r;B++)for(let l=0;l<r;l++)Me(h,w,(B*r+l)*N,m,B,l)}finally{h.b.fill(0)}let k=!1;return Object.freeze({publicKey:M,encapsulate:B=>{if(k)throw new Error("ML-KEM.encapsulate: prepared key used after clean()");let l=B===void 0,u=l?jt(v):B,F=bt(),z=new Uint8Array(64);try{return J(u,v,"message"),Dt(F,u,p,z),{cipherText:U(y,w,null,u,z.subarray(32,64),F),sharedSecret:ft(z.subarray(0,32))}}finally{F.b.fill(0),z.fill(0),l&&u.fill(0)}},decapsulate:(B,l)=>{if(k)throw new Error("ML-KEM.decapsulate: prepared key used after clean()");J(l,E,"secretKey"),B=ft(J(B,_,"cipherText"));let u=l.subarray(b,b+x),F=l.subarray(b+x,E-32);if(!Lt(u,M)||!Lt(F,p))throw new Error("ML-KEM.decapsulate: secretKey does not match prepared publicKey");let z=l.subarray(E-32,E),L=bt(),D=new Uint8Array(64),Z,C,P;try{return Z=q(B,l),Dt(L,Z,p,D),C=U(y,w,null,Z,D.subarray(32,64),L),P=Be.create({dkLen:32}).update(z).update(B).digest(),dn(B,C,D.subarray(0,32),P)}finally{L.b.fill(0),D.fill(0),Z!==void 0&&Z.fill(0),C!==void 0&&C.fill(0),P!==void 0&&P.fill(0)}},clean:()=>{k||(y.fill(0),w.fill(0),k=!0)}})}})}var hn=xr(ar[768],{cPackU:pr,uDecompU:yr,cPackV:dr,uDecompV:hr,cbd1:Ae});function Zt(t,e,r=()=>{}){if(!Array.isArray(t))throw new TypeError(`"${e}" expected array, got type=${typeof t}`);for(let n=0;n<t.length;n++)r(t[n],`${e}[${n}]`);return t}var et=(t,e,r)=>K(t,e,r),gt=G;function it(t,e="object"){if(t===null||typeof t!="object"||Array.isArray(t)||ArrayBuffer.isView(t)||Object.prototype.toString.call(t)!=="[object Object]")throw new TypeError(e==="object"?"expected valid options object":`"${e}" expected object, got type=${typeof t}`);return t}var pn=(t,e)=>Object.prototype.hasOwnProperty.call(t,e);function V(t,e){let r=t;if(pn(r,e))return t[e];if(e in r){for(let n=Object.getPrototypeOf(r);n!==null;n=Object.getPrototypeOf(n))if(pn(n,e)){if(n===Object.prototype)return;throw new TypeError(`param "${String(e)}" is invalid: expected own property`)}}}function at(t,e){if(typeof t!="function")throw new TypeError(`"${e}" is invalid: expected function, got ${typeof t}`);return t}var mn=Ot;var wn=t=>de(t),$t=Et,Ht=t=>Rt(t),Ct=BigInt(0),yn=BigInt(1),Er=t=>t?`"${t}" `:"";function nt(t,e=""){if(typeof t!="boolean")throw new TypeError(Er(e)+"expected boolean, got type="+typeof t);return t}function Br(t){if(typeof t=="bigint"){if(!st(t))throw new RangeError("positive bigint expected, got "+t)}else gt(t);return t}function Yt(t,e=""){if(typeof t!="number"){let r=e&&`"${e}" `;throw new TypeError(r+"expected number, got type="+typeof t)}if(!Number.isSafeInteger(t)){let r=e&&`"${e}" `;throw new RangeError(r+"expected safe integer, got "+t)}}function bn(t){if(typeof t!="string")throw new TypeError("hex string expected, got "+typeof t);return t===""?Ct:BigInt("0x"+t)}function Vt(t){return bn(Ot(t))}function ut(t){return bn(Ot(lt(K(t)).reverse()))}function Te(t,e){if(G(e),e===0)throw new Error("zero output length is invalid");t=Br(t);let r=e*2,n=t.toString(16);if(n.length>r)throw new RangeError("number is too large");return de(n.padStart(r,"0"))}function Xt(t,e){return Te(t,e).reverse()}function lt(t){return Uint8Array.from(et(t))}function st(t){return typeof t=="bigint"&&Ct<=t}function _e(t,e,r){return st(t)&&st(e)&&st(r)&&e<=t&&t<r}function dt(t,e,r,n){if(!_e(e,r,n))throw new RangeError("expected valid "+t+": "+r+" <= n < "+n+", got "+e)}function Ie(t){if(t<Ct)throw new Error("expected non-negative bigint, got "+t);return t===Ct?0:t.toString(2).length}var gn=t=>(gt(t,"n"),(yn<<BigInt(t))-yn);function rt(t,e={},r={},n="object"){it(t,n),it(e,"fields"),it(r,"optFields");function o(c,i,f){let d=n==="object"?`param "${String(c)}"`:`"${n}.${String(c)}"`,a;if(!f&&i==="function")a=t[c];else try{a=V(t,c)}catch{throw new TypeError(`${d} is invalid: expected own property`)}if(f&&a===void 0)return;let b=typeof a;if(b!==i||a===null)throw new TypeError(`${d} is invalid: expected ${i}, got ${b}`)}let s=(c,i)=>Object.entries(c).forEach(([f,d])=>o(f,d,i));s(e,!1),s(r,!0)}var X=BigInt(0),H=BigInt(1),ht=BigInt(2),Bn=BigInt(3),Se=BigInt(4),On=BigInt(5),Or=BigInt(7),Mn=BigInt(8),Mr=BigInt(9),Ar=BigInt(15),An=BigInt(16),Tr=BigInt("0x10000000000000000");function $(t,e){if(e<=X)throw new Error("mod: expected positive modulus, got "+e);let r=t%e;return r>=X?r:e+r}function _r(t,e,r){if(r<=H)throw new Error("pow: expected modulus > 1, got "+r);if(typeof e!="bigint")throw new TypeError("invalid exponent: expected bigint, got "+typeof e);if(e<X)throw new Error("invalid exponent, negatives unsupported");if(e===X)return H;if(e===H)return t;let n=t%r;if(n<X&&(n+=r),e<Tr){let i=H;for(;e>X;)e&H&&(i=i*n%r),n=n*n%r,e>>=H;return i}let o=[];for(;e>X;)o.push(Number(e&Ar)),e>>=Se;let s=new Array(16);s[0]=H,s[1]=n;for(let i=2;i<16;i++)s[i]=s[i-1]*n%r;let c=s[o[o.length-1]];for(let i=o.length-2;i>=0;i--){c=c*c%r,c=c*c%r,c=c*c%r,c=c*c%r;let f=o[i];f!==0&&(c=c*s[f]%r)}return c}function W(t,e,r){if(r<=H)throw new Error("pow2: expected modulus > 1, got "+r);if(e<X)throw new Error("pow2: expected non-negative exponent, got "+e);let n=t;for(;e-- >X;)n*=n,n%=r;return n}function xn(t,e){if(t===X)throw new Error("invert: expected non-zero number");if(e<=H)throw new Error("invert: expected modulus > 1, got "+e);let r=$(t,e),n=e,o=X,s=H;for(;r!==X;){let i=n/r,f=n-r*i,d=o-s*i;n=r,r=f,o=s,s=d}if(n!==H)throw new Error("invert: does not exist");return $(o,e)}function Re(t,e,r){let n=t;if(!n.eql(n.sqr(e),r))throw new Error("Cannot find square root")}function ve(t,e){if((t&H)===X)throw new Error(e+": expected odd modulus, got "+t)}function Tn(t,e){let r=t,n=(r.ORDER+H)/Se,o=r.pow(e,n);return Re(r,o,e),o}function Ir(t,e){let r=t,n=(r.ORDER-On)/Mn,o=r.mul(e,ht),s=r.pow(o,n),c=r.mul(e,s),i=r.mul(r.mul(c,ht),s),f=r.mul(c,r.sub(i,r.ONE));return Re(r,f,e),f}function Sr(t){let e=Wt(t),r=_n(t),n=r(e,e.neg(e.ONE)),o=r(e,n),s=r(e,e.neg(n)),c=(t+Or)/An;return((i,f)=>{let d=i,a=d.pow(f,c),b=d.mul(a,n),x=d.mul(a,o),E=d.mul(a,s),T=d.eql(d.sqr(b),f),S=d.eql(d.sqr(x),f);a=d.cmov(a,b,T),b=d.cmov(E,x,S);let _=d.eql(d.sqr(b),f),v=d.cmov(a,b,_);return Re(d,v,f),v})}function _n(t){if(t<Bn)throw new Error("sqrt is not defined for small field");ve(t,"tonelliShanks");let e=t-H,r=0;for(;e%ht===X;)e/=ht,r++;let n=ht,o=Wt(t);for(;At(o,n)===1;)if(n++>1e3)throw new Error("Cannot find square root: probably non-prime P");if(r===1)return Tn;let s=o.pow(n,e),c=(e+H)/ht;return function(f,d){let a=f;if(a.is0(d))return d;if(At(a,d)!==1)throw new Error("Cannot find square root");let b=r,x=a.mul(a.ONE,s),E=a.pow(d,e),T=a.pow(d,c);for(;!a.eql(E,a.ONE);){if(a.is0(E))throw new Error("Cannot find square root: probably non-prime P");let S=1,_=a.sqr(E);for(;!a.eql(_,a.ONE);)if(S++,_=a.sqr(_),S===b)throw new Error("Cannot find square root");let v=H<<BigInt(b-S-1),R=a.pow(x,v);b=S,x=a.sqr(R),E=a.mul(E,x),T=a.mul(T,R)}return T}}function Rr(t){return ve(t,"Fp.sqrt"),t%Se===Bn?Tn:t%Mn===On?Ir:t%An===Mr?Sr(t):_n(t)}var In=(t,e)=>($(t,e)&H)===H,vr=["create","isValid","is0","neg","inv","sqrt","sqr","eql","add","sub","mul","pow","div","addN","subN","mulN","sqrN"];function xt(t){if(it(t,"field"),typeof t.ORDER!="bigint")throw new TypeError('param "ORDER" is invalid: expected bigint, got '+typeof t.ORDER);Yt(t.BYTES,"BYTES"),Yt(t.BITS,"BITS");for(let e of vr)at(t[e],"field."+e);if(t.BYTES<1||t.BITS<1)throw new Error("invalid field: expected BYTES/BITS > 0");if(t.ORDER<=H)throw new Error("invalid field: expected ORDER > 1, got "+t.ORDER);return t}function Gt(t,e,r=!1){xt(t),Zt(e,"nums"),nt(r,"passZero");let n=t,o=new Array(e.length).fill(r?n.ZERO:void 0),s=e.reduce((i,f,d)=>n.is0(f)?i:(o[d]=i,n.mul(i,f)),n.ONE),c=n.inv(s);return e.reduceRight((i,f,d)=>n.is0(f)?i:(o[d]=n.mul(i,o[d]),n.mul(i,f)),c),o}function At(t,e){xt(t);let r=t;ve(r.ORDER,"FpLegendre");let n=(r.ORDER-H)/ht,o=r.pow(e,n),s=r.eql(o,r.ONE),c=r.eql(o,r.ZERO),i=r.eql(o,r.neg(r.ONE));if(!s&&!c&&!i)throw new Error("invalid Legendre symbol result");return s?1:c?0:-1}function kr(t,e){if(e!==void 0&&gt(e),t<=X)throw new Error("invalid n length: expected positive n, got "+t);if(e!==void 0&&e<1)throw new Error("invalid n length: expected positive bit length, got "+e);let r=Ie(t);if(e!==void 0&&e<r)throw new Error(`invalid n length: expected nBitLength (${e}) >= bitLen(n) (${r})`);let n=e!==void 0?e:r,o=Math.ceil(n/8);return{nBitLength:n,nByteLength:o}}var En=new WeakMap,Kt=class{constructor(e,r={}){I(this,"ORDER");I(this,"BITS");I(this,"BYTES");I(this,"isLE");I(this,"ZERO",X);I(this,"ONE",H);I(this,"_lengths");I(this,"_mod");if(e<=H)throw new Error("invalid field: expected ORDER > 1, got "+e);let n;this.isLE=!1,rt(r,{},{BITS:"number",sqrt:"function",isLE:"boolean",allowedLengths:"object",modFromBytes:"boolean"});let o=V(r,"BITS"),s=V(r,"sqrt"),c=V(r,"isLE"),i=V(r,"allowedLengths"),f=V(r,"modFromBytes");typeof o=="number"&&(n=o),typeof s=="function"&&Object.defineProperty(this,"sqrt",{value:s,enumerable:!0}),typeof c=="boolean"&&(this.isLE=c),i&&(this._lengths=Object.freeze(i.slice())),typeof f=="boolean"&&(this._mod=f);let{nBitLength:d,nByteLength:a}=kr(e,n);if(a>2048)throw new Error("invalid field: expected ORDER of <= 2048 bytes");this.ORDER=e,this.BITS=d,this.BYTES=a,Object.freeze(this)}create(e){return $(e,this.ORDER)}isValid(e){if(typeof e!="bigint")throw new TypeError("invalid field element: expected bigint, got "+typeof e);return X<=e&&e<this.ORDER}is0(e){return e===X}isValidNot0(e){return!this.is0(e)&&this.isValid(e)}isOdd(e){return(e&H)===H}neg(e){return $(-e,this.ORDER)}eql(e,r){return e===r}sqr(e){return $(e*e,this.ORDER)}add(e,r){return $(e+r,this.ORDER)}sub(e,r){return $(e-r,this.ORDER)}mul(e,r){return $(e*r,this.ORDER)}pow(e,r){return _r(e,r,this.ORDER)}div(e,r){return $(e*xn(r,this.ORDER),this.ORDER)}sqrN(e){return e*e}addN(e,r){return e+r}subN(e,r){return e-r}mulN(e,r){return e*r}inv(e){return xn(e,this.ORDER)}sqrt(e){let r=En.get(this);return r||En.set(this,r=Rr(this.ORDER)),r(this,e)}toBytes(e){return this.isLE?Xt(e,this.BYTES):Te(e,this.BYTES)}fromBytes(e,r=!1){et(e),nt(r,"skipValidation");let{_lengths:n,BYTES:o,isLE:s,ORDER:c,_mod:i}=this;if(n){if(e.length<1||!n.includes(e.length)||e.length>o)throw new Error("Field.fromBytes: expected "+n+" bytes, got "+e.length);let d=new Uint8Array(o);d.set(e,s?0:d.length-e.length),e=d}if(e.length!==o)throw new Error("Field.fromBytes: expected "+o+" bytes, got "+e.length);let f=s?ut(e):Vt(e);if(i&&(f=$(f,c)),!r&&!this.isValid(f))throw new Error("invalid field element: outside of range 0..ORDER");return f}invertBatch(e){return Gt(this,e,!0)}cmov(e,r,n){return nt(n,"condition"),n?r:e}};function Wt(t,e={}){return Object.freeze(Kt.prototype),new Kt(t,e)}var Le=BigInt(0),Tt=BigInt(1),jr=BigInt(4),ke=16,Sn=128,Lr=5,Rn=2**31;function Jt(t){let e=t;if(typeof e!="function")throw new TypeError('"Point" expected constructor, got type='+typeof t);at(e.fromAffine,"Point.fromAffine"),at(e.fromBytes,"Point.fromBytes"),at(e.fromHex,"Point.fromHex"),it(e.BASE,"Point.BASE"),it(e.ZERO,"Point.ZERO"),xt(e.Fp),xt(e.Fn)}function kn(t,e){Jt(t),jn(e,t);let r=Gt(t.Fp,e.map(n=>n.Z));return e.map((n,o)=>t.fromAffine(n.toAffine(r[o])))}function Nr(t,e,r=1){if(gt(t,"windowSize"),t<r||t>e)throw new RangeError("invalid window size, expected ["+r+".."+e+"], got W="+t)}function Ur(t,e){let r=t*(4*e+128);if(r>Rn)throw new RangeError("invalid window size: table would need ~"+Math.ceil(r/2**20)+" MiB, max "+Rn/2**20+" MiB")}function qr(t,e){if(t!==void 0){at(t,"randomBytes");try{let r=t(e);if(!$t(r)||r.length!==e)return}catch{return}return t}}function jn(t,e){Zt(t,"points"),t.forEach((r,n)=>{if(!(r instanceof e))throw new Error("invalid point at index "+n)})}function Dr(t,e,r){if(!Array.isArray(t))throw new Error("array of scalars expected");t.forEach((n,o)=>{if(!(r===void 0?e.isValid(n):st(n)&&n<r))throw new Error("invalid scalar at index "+o)})}var Ln=new WeakMap;function je(t){return Ln.get(t)||1}function Fr(t,e){let r=t.double(),n=[t];for(let o=1;o<e;o++)n.push(n[o-1].add(r));return n}function zr(t,e){let r=2**e,n=r/2,o=BigInt(r-1),s=[];for(;t>Le;){let c=0;t&Tt&&(c=Number(t&o),c>=n&&(c-=r),t-=BigInt(c)),s.push(c),t>>=Tt}return s}function Pr(t,e,r){let n=2**e,o=n/2,s=BigInt(n-1),c=BigInt(e),i=[];for(let f=0;f<r;f++){let d=Number(t&s);t>>=c,d>o&&(d-=n,t+=Tt),i.push(d)}if(t!==Le)throw new Error("invalid wnaf");return i}function Cr(t,e,r){let n=0;for(let s of r)n=Math.max(n,s.length);let o=t;for(let s=n-1;s>=0;s--){s!==n-1&&(o=o.double());for(let c=0;c<r.length;c++){let i=r[c][s];if(i){let f=e[c][Math.abs(i)-1>>1];o=o.add(i<0?f.negate():f)}}}return o}var Qt=class{constructor(e,r){I(this,"Point");I(this,"BASE");I(this,"ZERO");I(this,"randomBytes");I(this,"wnafPrecomputes",new WeakMap);I(this,"baseCanBeBlinded");I(this,"bits");Jt(e),this.randomBytes=qr(r,ke),this.Point=e,this.BASE=e.BASE,this.ZERO=e.ZERO,this.bits=e.Fn.BITS}buildWnafTable(e,r,n){let o=Math.ceil(n/r)+1,s=2**(r-1),c=[],i=e;for(let f=0;f<o;f++){let d=i;for(let a=0;a<s;a++)c.push(d),d=d.add(i);i=c[c.length-1].double()}return{W:r,bits:n,windows:o,comp:c}}wnafCachedCT(e,r){let{W:n,windows:o,comp:s}=e,c=2**(n-1),i=Pr(r,n,o),f=this.ZERO,d=this.BASE;for(let a=0;a<o;a++){let b=i[a],x=a*c,E=Math.abs(b)-1,T=s[x];for(let _=1;_<c;_++)T=_===E?s[x+_]:T;let S=T.negate();b===0?d=d.add(s[x]):f=f.add(b<0?S:T)}return{p:f,f:d}}getWnafPrecomputes(e,r,n,o){let s=this.wnafPrecomputes.get(r),c=s?.find(i=>i.W===e&&i.bits===n);return c||(c=this.buildWnafTable(r,e,n),typeof o=="function"&&(c={...c,comp:o(c.comp)}),s||(s=[],this.wnafPrecomputes.set(r,s)),s.push(c)),c}assertPoint(e){if(!(e instanceof this.Point))throw new TypeError('"point" expected Point instance, got type='+typeof e)}validateMulInput(e,r){if(this.assertPoint(e),!_e(r,Tt,this.Point.Fn.ORDER))throw new Error("invalid scalar")}runCT(e,r,n,o){let s=je(e);return s===1?this.fixedWindowCT(e,r,n):this.wnafCachedCT(this.getWnafPrecomputes(s,e,n,o),r)}mulCT(e,r,n){return this.validateMulInput(e,r),this.runCT(e,r,this.bits,n)}mulCTBlinded(e,r,n){if(this.validateMulInput(e,r),this.randomBytes===void 0)throw new Error("randomBytes is required for scalar blinding");let o=this.Point.Fn.BITS+Sn,s=this.randomBytes(ke);if(!$t(s)||s.length!==ke)throw new Error("randomBytes returned invalid byte array");s[0]=s[0]&63|128;let c=r+Vt(s)*this.Point.Fn.ORDER;return this.runCT(e,c,o,n)}fixedWindowCT(e,r,n){let o=Lr,s=1<<o,c=gn(o),i=new Array(s);i[0]=this.ZERO;for(let a=1;a<s;a++)i[a]=i[a-1].add(e);let f=Math.ceil(n/o),d=this.ZERO;for(let a=f-1;a>=0;a--){if(a!==f-1)for(let E=0;E<o;E++)d=d.double();let b=Number(r>>BigInt(a*o)&c),x=i[0];for(let E=1;E<s;E++)x=E===b?i[E]:x;d=d.add(x)}return{p:d,f:d}}shouldBlind(e,r){return this.randomBytes===void 0?!1:r===Tt?!0:e!==this.BASE?!1:(this.baseCanBeBlinded===void 0&&(this.baseCanBeBlinded=this.mulUnsafe(this.BASE,this.Point.Fn.ORDER).is0()),this.baseCanBeBlinded)}mulSecret(e,r,n,o){return this.shouldBlind(e,n)?this.mulCTBlinded(e,r,o):this.mulCT(e,r,o)}mulUnsafe(e,r,n){if(this.assertPoint(e),!st(r))throw new Error("invalid scalar");let o=je(e);if(o===1||r>=this.Point.Fn.ORDER)return Zr(this.Point,[e],[r],!0);let s=this.getWnafPrecomputes(o,e,this.bits,n);return this.wnafCachedCT(s,r).p}setWindowSize(e,r){this.assertPoint(e),Nr(r,this.bits);let n=Math.ceil((this.bits+Sn)/r)+1;Ur(n*2**(r-1),this.Point.Fp.BYTES),Ln.set(e,r),this.wnafPrecomputes.delete(e)}hasWindowSize(e){return je(e)!==1}};function Zr(t,e,r,n=!1){if(Jt(t),jn(e,t),nt(n,"allowOversized"),Dr(r,t.Fn,n?t.Fn.ORDER**jr:void 0),e.length!==r.length)throw new Error("arrays of points and scalars must have equal length");let o=e.map(c=>Fr(c,4)),s=r.map(c=>zr(c,4));return Cr(t.ZERO,o,s)}function vn(t,e,r){if(e){if(e.ORDER!==t)throw new Error("Field.ORDER must match order: Fp == p, Fn == n");return xt(e),e}else return Wt(t,{isLE:r})}function Nn(t,e,r={},n){if(t!=="weierstrass"&&t!=="edwards")throw new Error('expected curve type "weierstrass" or "edwards"');if(n===void 0&&(n=t==="edwards"),!e||typeof e!="object")throw new Error(`expected valid ${t} CURVE object`);rt(r);let o=t==="weierstrass"?"b":"d",s={};for(let f of["p","n","h","Gx","Gy","a",o]){let d=V(e,f);d!==void 0&&(s[f]=d)}for(let f of["p","n","h"]){let d=s[f];if(!(st(d)&&d!==Le))throw new Error(`CURVE.${f} must be positive bigint`)}let c=vn(s.p,V(r,"Fp"),n),i=vn(s.n,V(r,"Fn"),n);for(let f of["Gx","Gy","a",o])if(!c.isValid(s[f]))throw new Error(`CURVE.${f} must be valid field element of CURVE.Fp`);return e=Object.freeze({...e,...s}),{CURVE:e,Fp:c,Fn:i}}function Ne(t,e){return function(n){let o=t(n);return{secretKey:o,publicKey:e(o)}}}var te=BigInt(0),_t=BigInt(1),ee=BigInt(2),$r=BigInt(4),Un=BigInt(8);function Hr(t,e,r,n){let o=t.sqr(r),s=t.sqr(n),c=t.add(t.mul(e.a,o),s),i=t.add(t.ONE,t.mul(e.d,t.mul(o,s)));return t.eql(c,i)}function qn(t,e={}){rt(e,{},{FpFnLE:"boolean"},"extraOpts");let r=e,n=Nn("edwards",t,r,V(r,"FpFnLE")),{Fp:o,Fn:s}=n,c=n.CURVE,{h:i}=c;if(At(o,c.a)!==1)throw new Error("edwards: CURVE.a must be a square in Fp for complete addition formulas");if(At(o,c.d)!==-1)throw new Error("edwards: CURVE.d must be a non-square in Fp for complete addition formulas");rt(r,{},{uvRatio:"function",randomBytes:"function"});let f=V(r,"randomBytes")??Ht,d=V(r,"uvRatio"),a=ee<<BigInt(o.BYTES*8)-_t;if(!o.isLE)throw new RangeError("edwards: Fp must be little-endian");if(o.ORDER>=a>>_t)throw new RangeError("edwards: Fp needs a spare top bit for the sign of x, use wider Fp");function b(q){if(!o.isOdd)throw new Error("Field does not have .isOdd()");return o.isOdd(q)}let x=d===void 0?(q,A)=>{try{return{isValid:!0,value:o.sqrt(o.div(q,A))}}catch{return{isValid:!1,value:te}}}:d;if(!Hr(o,c,c.Gx,c.Gy))throw new Error("bad curve params: generator point");let E=o.eql(c.a,o.neg(o.ONE))?q=>o.neg(q):o.eql(c.a,o.ONE)?q=>q:q=>o.mul(c.a,q);function T(q,A,O=!1){let M=O?_t:te;return dt("coordinate "+q,A,M,o.ORDER),A}function S(q){if(!(q instanceof _))throw new Error("EdwardsPoint expected")}let U=class U{constructor(A,O,M,y){I(this,"X");I(this,"Y");I(this,"Z");I(this,"T");this.X=T("x",A),this.Y=T("y",O),this.Z=T("z",M,!0),this.T=T("t",y),Object.freeze(this)}static CURVE(){return c}static fromAffine(A){if(A instanceof U)throw new Error("extended point not allowed");let{x:O,y:M}=A||{};return T("x",O),T("y",M),new U(O,M,o.ONE,o.mul(O,M))}static fromBytes(A,O=!1){let M=o.BYTES,{a:y,d:p}=c;A=lt(et(A,M,"point")),nt(O,"zip215");let w=lt(A),m=A[M-1];w[M-1]=m&-129;let h=ut(w),k=O?a:o.ORDER;dt("point.y",h,te,k);let B=o.sqr(h),l=o.sub(B,o.ONE),u=o.sub(o.mulN(p,B),y),{isValid:F,value:z}=x(l,u);if(!F)throw new RangeError("bad point: invalid y coordinate");let L=b(z),D=(m&128)!==0;if(!O&&o.is0(z)&&D)throw new RangeError("bad point: x=0 and x_0=1");return D!==L&&(z=o.neg(z)),U.fromAffine({x:z,y:O?o.create(h):h})}static fromHex(A,O=!1){return U.fromBytes(wn(A),O)}get x(){return this.toAffine().x}get y(){return this.toAffine().y}precompute(A=6,O=!0){return nt(O,"isLazy"),R.setWindowSize(this,A),O||this.multiply(ee),this}assertValidity(){let A=this,{a:O,d:M}=c;if(A.is0())throw new RangeError("bad point: ZERO");let{X:y,Y:p,Z:w,T:m}=A,h=o.sqr(y),k=o.sqr(p),B=o.sqr(w),l=o.sqr(B),u=o.mul(h,O),F=o.mul(o.add(u,k),B),z=o.add(l,o.mul(M,o.mul(h,k)));if(!o.eql(F,z))throw new RangeError("bad point: equation left != right (1)");let L=o.mul(y,p),D=o.mul(w,m);if(!o.eql(L,D))throw new RangeError("bad point: equation left != right (2)")}equals(A){S(A);let{X:O,Y:M,Z:y}=this,{X:p,Y:w,Z:m}=A,h=o.mul(O,m),k=o.mul(p,y),B=o.mul(M,m),l=o.mul(w,y);return o.eql(h,k)&&o.eql(B,l)}is0(){return this.equals(U.ZERO)}negate(){return new U(o.neg(this.X),this.Y,this.Z,o.neg(this.T))}double(){let{X:A,Y:O,Z:M}=this,y=o.sqr(A),p=o.sqr(O),w=o.mul(o.sqr(M),ee),m=E(y),h=o.addN(A,O),k=o.sub(o.subN(o.sqr(h),y),p),B=o.addN(m,p),l=o.subN(B,w),u=o.subN(m,p),F=o.mul(k,l),z=o.mul(B,u),L=o.mul(k,u),D=o.mul(l,B);return new U(F,z,D,L)}add(A){S(A);let{d:O}=c,{X:M,Y:y,Z:p,T:w}=this,{X:m,Y:h,Z:k,T:B}=A,l=o.mul(M,m),u=o.mul(y,h),F=o.mul(o.mulN(w,O),B),z=o.mul(p,k),L=o.sub(o.subN(o.mulN(o.addN(M,y),o.addN(m,h)),l),u),D=o.subN(z,F),Z=o.addN(z,F),C=o.sub(u,E(l)),P=o.mul(L,D),ot=o.mul(Z,C),It=o.mul(L,C),ie=o.mul(D,Z);return new U(P,ot,ie,It)}subtract(A){return S(A),this.add(A.negate())}multiply(A){if(!s.isValidNot0(A))throw new RangeError("invalid scalar: expected 1 <= sc < curve.n");let{p:O,f:M}=R.mulSecret(this,A,i,v);return v([O,M])[0]}multiplyUnsafe(A){if(!s.isValid(A))throw new RangeError("invalid scalar: expected 0 <= sc < curve.n");return A===te?U.ZERO:this.is0()||A===_t?this:R.mulUnsafe(this,A,v)}isSmallOrder(){return this.clearCofactor().is0()}isTorsionFree(){return R.mulUnsafe(this,c.n).is0()}toAffine(A){let O=this,M=A;if(M!=null&&typeof M!="bigint")throw new TypeError('"invertedZ" expected bigint, got type='+typeof M);let{X:y,Y:p,Z:w}=O,m=O.is0();M==null&&(M=m?o.create(Un):o.inv(w));let h=o.mul(y,M),k=o.mul(p,M),B=o.mul(w,M);if(m)return{x:o.ZERO,y:o.ONE};if(!o.eql(B,o.ONE))throw new Error("invZ was invalid");return{x:h,y:k}}clearCofactor(){return i===_t?this:i===ee?this.double():i===$r?this.double().double():i===Un?this.double().double().double():this.multiplyUnsafe(i)}toBytes(){let{x:A,y:O}=this.toAffine(),M=o.toBytes(O);return M[M.length-1]|=b(A)?128:0,M}toHex(){return mn(this.toBytes())}toString(){return`<Point ${this.is0()?"ZERO":this.toHex()}>`}};I(U,"BASE",new U(c.Gx,c.Gy,o.ONE,o.mul(c.Gx,c.Gy))),I(U,"ZERO",new U(o.ZERO,o.ONE,o.ONE,o.ZERO)),I(U,"Fp",o),I(U,"Fn",s);let _=U,v=q=>kn(_,q),R=new Qt(_,f);return R.bits>=6&&_.BASE.precompute(6),Object.freeze(_.prototype),Object.freeze(_),_}var pt=BigInt(0),Q=BigInt(1),ne=BigInt(2);function Dn(t,e){return t+e-(e>>Q<<Q)}function Yr(t){let e=BigInt(6)*t;return(r,n,o)=>{let s=n+o,i=((e+o-n)*r+n)%t;return{x_2:i,x_3:s-i}}}function Vr(t){rt(t,{P:"bigint",type:"string",adjustScalarBytes:"function",powPminus2:"function"},{randomBytes:"function",scalarMultBase:"function"});let e=t;return Object.freeze({...e,P:e.P,type:e.type,adjustScalarBytes:e.adjustScalarBytes,powPminus2:e.powPminus2,randomBytes:V(e,"randomBytes"),scalarMultBase:V(e,"scalarMultBase")})}function Fn(t){let e=Vr(t),{P:r,type:n,adjustScalarBytes:o,powPminus2:s,randomBytes:c}=e,i=e.scalarMultBase,f=n==="x25519";if(!f&&n!=="x448")throw new Error("invalid type");let d=c===void 0?Ht:c,a=f?255:448,b=Yr(r),x=f?32:56,E=BigInt(f?9:5),T=BigInt(f?121665:39081),S=f?ne**BigInt(254):ne**BigInt(447),_=f?BigInt(8)*(ne**BigInt(251)-Q):BigInt(4)*(ne**BigInt(445)-Q),v=S+_+Q,R=u=>$(u,r),U=q(E);function q(u){return Xt(R(u),x)}function A(u){let F=lt(et(u,x,"uCoordinate"));return f&&(F[31]&=127),R(ut(F))}function O(u){return ut(o(lt(et(u,x,"scalar"))))}let M=new Set(f?[pt,Q,r-Q,BigInt("325606250916557431795983626356110631294008115727848805560023387167927233504"),BigInt("39382357235489614581723060781553021112529911719440698176882885853963445705823")]:[pt,Q,r-Q]);function y(u,F){let z=A(F);if(M.has(z))throw new Error("invalid private or public key received");let L=h(z,O(u));if(L===pt)throw new Error("invalid private or public key received");return q(L)}function p(u){if(i===void 0)return y(u,U);let F=O(u);dt("scalar",F,S,v);let z=R(i(F));if(z===pt)throw new Error("invalid private or public key received");return q(z)}let w=p,m=y;function h(u,F){dt("u",u,pt,r),dt("scalar",F,S,v);let z=F,L=r+u,D=Q,Z=pt,C=u,P=Q,ot=z^z>>Q;for(let se=BigInt(a-1);se>=pt;se--){let Ue=Dn(r,ot>>se);({x_2:D,x_3:C}=b(Ue,D,C)),{x_2:Z,x_3:P}=b(Ue,Z,P);let ce=D+Z,fe=R(ce*ce),ae=D-Z,qe=R(ae*ae),De=fe-qe,Hn=C+P,Yn=C-P,Fe=R(Yn*ce),ze=R(Hn*ae),Pe=Fe+ze,Ce=Fe-ze;C=R(Pe*Pe),P=R(L*R(Ce*Ce)),D=R(fe*qe),Z=R(De*(fe+R(T*De)))}let It=Dn(r,z);({x_2:D,x_3:C}=b(It,D,C)),{x_2:Z,x_3:P}=b(It,Z,P);let ie=s(Z);return R(D*ie)}let k={secretKey:x,publicKey:x,seed:x},B=u=>(u=u===void 0?d(x):u,et(u,k.seed,"seed"),u),l={randomSecretKey:B};return Object.freeze(k),Object.freeze(l),Object.freeze({keygen:Ne(B,w),getSharedSecret:m,getPublicKey:w,scalarMult:y,scalarMultBase:p,utils:l,GuBytes:U.slice(),lengths:k})}var zn=BigInt(0),Xr=BigInt(1),Pn=BigInt(2),Kr=BigInt(3),Gr=BigInt(5),Wr=BigInt(8),re=BigInt("0x7fffffffffffffffffffffffffffffffffffffffffffffffffffffffffffffed"),Qr={p:re,n:BigInt("0x1000000000000000000000000000000014def9dea2f79cd65812631a5cf5d3ed"),h:Wr,a:BigInt("0x7fffffffffffffffffffffffffffffffffffffffffffffffffffffffffffffec"),d:BigInt("0x52036cee2b6ffe738cc740797779e89800700a4d4141d8ab75eb4dca135978a3"),Gx:BigInt("0x216936d3cd6e53fec0a4e231fdd6dc5c692cc7609525a7b2c9562d608f25d51a"),Gy:BigInt("0x6666666666666666666666666666666666666666666666666666666666666658")};function $n(t){let e=BigInt(10),r=BigInt(20),n=BigInt(40),o=BigInt(80),s=re,i=t*t%s*t%s,f=W(i,Pn,s)*i%s,d=W(f,Xr,s)*t%s,a=W(d,Gr,s)*d%s,b=W(a,e,s)*a%s,x=W(b,r,s)*b%s,E=W(x,n,s)*x%s,T=W(E,o,s)*E%s,S=W(T,o,s)*E%s,_=W(S,e,s)*a%s;return{pow_p_5_8:W(_,Pn,s)*t%s,b2:i}}function Jr(t){return t[0]&=248,t[31]&=127,t[31]|=64,t}var Cn=BigInt("19681161376707505956807079304988542015446066515923890162744021073123829784752");function to(t,e){let r=re,n=$(e*e*e,r),o=$(n*n*e,r),s=$n(t*o).pow_p_5_8,c=$(t*n*s,r),i=$(e*c*c,r),f=c,d=$(c*Cn,r),a=i===t,b=i===$(-t,r),x=i===$(-t*Cn,r);return a&&(c=f),(b||x)&&(c=d),In(c,r)&&(c=$(-c,r)),{isValid:a||b,value:c}}var Zn=qn(Qr,{uvRatio:to});var oe=(()=>{let t=re,e=r=>{let{pow_p_5_8:n,b2:o}=$n(r);return $(W(n,Kr,t)*o,t)};return Fn({P:t,type:"x25519",powPminus2:e,adjustScalarBytes:Jr,scalarMultBase:r=>{let n=$(r,Zn.Fn.ORDER);if(n===zn)return zn;let o=Zn.BASE.multiply(n);return $((o.Z+o.Y)*e($(o.Z-o.Y,t)),t)}})})();globalThis.PraxisherzPQ={mlkemVerkapseln:t=>hn.encapsulate(t),x25519Paar:()=>{let t=oe.utils.randomSecretKey();return{sk:t,pk:oe.getPublicKey(t)}},x25519Geheim:(t,e)=>oe.getSharedSecret(t,e)};})();
/*! Bundled license information:

@noble/post-quantum/utils.js:
@noble/post-quantum/ml-kem.js:
  (*! noble-post-quantum - MIT License (c) 2024 Paul Miller (paulmillr.com) *)

@noble/curves/utils.js:
@noble/curves/abstract/modular.js:
@noble/curves/abstract/curve.js:
@noble/curves/abstract/edwards.js:
@noble/curves/abstract/montgomery.js:
@noble/curves/ed25519.js:
  (*! noble-curves - MIT License (c) 2022 Paul Miller (paulmillr.com) *)
*/
/* ---- Ende des Bündels (gleich briefkasten/public/pq.js, Test hält es gleich); ab hier Praxisherz ---- */
/*
 * Praxisherz-Hinweise: Online-Anfrage (Rezept, Überweisung, Sonstiges; ab 0.8.0 mehrere Anliegen in einer Anfrage, mehrere Überweisungen).
 * Das Formular wird im Browser verschlüsselt: ab 0.9.0 hybrid und nachquantensicher (X25519 + ML-KEM-768 aus pq.js, beide Geheimnisse in
 * HKDF-SHA-256), mit einem älteren Schlüssel des Praxisservers ECDH P-256 (Web Crypto); daraus ein AES-256-GCM-Schlüssel. WordPress speichert
 * nur den Geheimtext.
 * Ab 0.16.0 auch der Akuttermin (Kachel, Kurzcode, Absage-Seite /?pt) mit demselben Verfahren und eigenem Schlüssel, dazu die Direktlinks
 * ?anfrage=akut und ?anfrage=kontakt (zum Beispiel fürs Google-Unternehmensprofil).
 * Ab 0.18.0 zeigt die Seite /?pt Tag und Uhrzeit (stehen im Link hinter „#“), dazu Verschieben, neue Zeit nach einer Absage der Praxis und Handykalender.
 * Ab 0.19.0 weitere Terminarten (Kachel „Termin buchen“, ?anfrage=termin) mit einer Frage davor und Zeitwahl nach Tageszeit, Wochentag und Datum, dazu die
 * Seite /?pb für den Terminlink der Praxis.
 * Spamschutz: Ticket vom Plugin (Mindestzeit, einmal gültig) und eine kleine Rechenaufgabe (SHA-256 mit führenden Null-Bits).
 * Kein Cookie, keine fremden Dienste.
 */
(function () {
  'use strict';
  var INFO = 'praxisherz-anfrage-v1';
  var INFO2 = 'praxisherz-anfrage-v2';
  var kodierer = new TextEncoder();
  var krypto = (typeof globalThis !== 'undefined' && globalThis.crypto) || (typeof window !== 'undefined' && window.crypto);

  function b64(bytes) {
    var s = '';
    var u = new Uint8Array(bytes);
    for (var i = 0; i < u.length; i++) s += String.fromCharCode(u[i]);
    return btoa(s);
  }
  function vonB64(text) {
    var s = atob(text);
    var u = new Uint8Array(s.length);
    for (var i = 0; i < s.length; i++) u[i] = s.charCodeAt(i);
    return u;
  }

  /**
   * Feste Längen des Klartexts in Byte: Die Länge des Geheimtexts soll nicht verraten, was oder wie viel jemand schreibt. Die letzte Stufe ist das
   * Größte, was das Plugin annimmt (20000 Byte mit dem GCM-Etikett).
   */
  var STUFEN = [8192, 16384, 19968];
  /** Daten als JSON in Byte, mit dem Feld „fuell“ auf die nächste Stufe aufgefüllt (gezählt in Byte, nicht in Zeichen); der Praxisserver entfernt es. */
  function auffuellen(daten, stufen) {
    var leer = kodierer.encode(JSON.stringify(Object.assign({}, daten, {fuell: ''}))).length;
    var ziel = stufen.filter(function (s) { return s >= leer; })[0];
    return kodierer.encode(JSON.stringify(ziel ? Object.assign({}, daten, {fuell: ' '.repeat(ziel - leer)}) : daten));
  }

  /** Fassung 2: Schlüssel „PHQ1“ + X25519 (32) + ML-KEM-768 (1184); liefert {v:2, epk, kem, iv, ct}. Gleich wie im Briefkasten (formular.js). */
  async function verschluesseln2(daten, schluessel, info2, stufen) {
    var s = krypto.subtle;
    var P = (typeof globalThis !== 'undefined' && globalThis.PraxisherzPQ) || null;
    if (!P) throw new Error('Das Sicherheitsmodul (pq.js) wurde nicht geladen.');
    var k = P.mlkemVerkapseln(schluessel.slice(36));
    var paar = P.x25519Paar();
    var xGeheim = P.x25519Geheim(paar.sk, schluessel.slice(4, 36));
    var ikm = new Uint8Array(64);
    ikm.set(k.sharedSecret, 0);
    ikm.set(xGeheim, 32);
    var salz = new Uint8Array(32 + k.cipherText.length);
    salz.set(paar.pk, 0);
    salz.set(k.cipherText, 32);
    var hk = await s.importKey('raw', ikm, 'HKDF', false, ['deriveKey']);
    var aes = await s.deriveKey({name: 'HKDF', hash: 'SHA-256', salt: salz, info: kodierer.encode(info2 || INFO2)}, hk, {name: 'AES-GCM', length: 256}, false, ['encrypt']);
    var iv = krypto.getRandomValues(new Uint8Array(12));
    var ct = await s.encrypt({name: 'AES-GCM', iv: iv, additionalData: kodierer.encode(info2 || INFO2)}, aes, auffuellen(daten, stufen || STUFEN));
    ikm.fill(0); xGeheim.fill(0); paar.sk.fill(0);
    return {v: 2, epk: b64(paar.pk), kem: b64(k.cipherText), iv: b64(iv), ct: b64(ct)};
  }

  /** Daten verschlüsseln: Fassung 2 bei einem Schlüssel „PHQ1…“, sonst {v:1, epk, iv, ct} (ct mit 16 Byte GCM-Etikett am Ende). */
  async function verschluesseln(daten, schluesselB64, info, info2, stufen) {
    var roh = vonB64(schluesselB64);
    if (roh.length === 1220 && roh[0] === 0x50 && roh[1] === 0x48 && roh[2] === 0x51 && roh[3] === 0x31) return verschluesseln2(daten, roh, info2, stufen);
    info = info || INFO;
    var s = krypto.subtle;
    var praxis = await s.importKey('spki', vonB64(schluesselB64), {name: 'ECDH', namedCurve: 'P-256'}, false, []);
    var eigen = await s.generateKey({name: 'ECDH', namedCurve: 'P-256'}, true, ['deriveBits']);
    var bits = await s.deriveBits({name: 'ECDH', public: praxis}, eigen.privateKey, 256);
    var epk = new Uint8Array(await s.exportKey('raw', eigen.publicKey));
    var hk = await s.importKey('raw', bits, 'HKDF', false, ['deriveKey']);
    var aes = await s.deriveKey({name: 'HKDF', hash: 'SHA-256', salt: epk, info: kodierer.encode(info)}, hk, {name: 'AES-GCM', length: 256}, false, ['encrypt']);
    var iv = krypto.getRandomValues(new Uint8Array(12));
    var ct = await s.encrypt({name: 'AES-GCM', iv: iv, additionalData: kodierer.encode(info)}, aes, auffuellen(daten, stufen || STUFEN));
    return {v: 1, epk: b64(epk), iv: b64(iv), ct: b64(ct)};
  }

  function nullBits(h, bits) {
    var voll = Math.floor(bits / 8);
    for (var i = 0; i < voll; i++) if (h[i] !== 0) return false;
    var rest = bits % 8;
    return rest === 0 || (h[voll] >> (8 - rest)) === 0;
  }

  /** Rechenaufgabe: kleinste Zahl, für die SHA-256(Ticket:Zahl) mit „bits“ Null-Bits beginnt (gleich wie im Plugin). */
  async function rechnen(ticket, bits) {
    for (var n = 0; n < 50000000; n++) {
      var h = new Uint8Array(await krypto.subtle.digest('SHA-256', kodierer.encode(ticket + ':' + n)));
      if (nullBits(h, bits)) return String(n);
    }
    throw new Error('Rechenaufgabe');
  }

  /** Text aus data-texte (vom Plugin geprüft), sonst der Standard; wird nur als reiner Text eingesetzt. */
  function textAus(box, name, standard) {
    var t = null;
    try { t = JSON.parse(box.getAttribute('data-texte') || 'null'); } catch (e) { t = null; }
    return t && typeof t[name] === 'string' && t[name] !== '' ? t[name] : standard;
  }

  /** Gewählte Anliegen (Kacheln zum Ankreuzen; sie stehen außerhalb des Formulars und hängen über form="…" daran). */
  function gewaehlt(box) {
    var arten = [];
    box.querySelectorAll('input[name="art"]').forEach(function (c) { if (c.checked) arten.push(c.value); });
    return arten;
  }

  /**
   * Formularinhalt als Daten für die Praxis: Name, Geburtsdatum, Telefon einmal, dazu je gewähltem Anliegen ein Eintrag in „anliegen“
   * (jede Überweisung ein eigener Eintrag). Der Praxisserver legt alles als eine Anfrage ins Modul Telefon.
   */
  function datenAus(form, arten) {
    var wert = function (e) { return e && typeof e.value === 'string' ? e.value.trim() : ''; };
    var feld = function (n) { return wert(form.elements[n]); };
    var wahl = function (n) { return (form.querySelector('input[name="' + n + '"]:checked') || {}).value || ''; };
    var d = {vorname: feld('vorname'), nachname: feld('nachname'), geburtsdatum: feld('geburtsdatum'), telefon: feld('telefon'),
      einwilligung: !!(form.elements.einwilligung && form.elements.einwilligung.checked), anliegen: []};
    arten.forEach(function (art) {
      var teil = form.querySelector('.ph-af-teil[data-art="' + art + '"]');
      if (!teil) return;
      if (art === 'rezept') {
        var meds = [];
        teil.querySelectorAll('.ph-af-med').forEach(function (z) {
          var name = wert(z.querySelector('[name="med_name"]'));
          if (name) meds.push({name: name, staerke: wert(z.querySelector('[name="med_staerke"]')), menge: wert(z.querySelector('[name="med_menge"]'))});
        });
        d.anliegen.push({art: 'rezept', medikamente: meds, abgabe: wahl('abgabe_rezept')});
      } else if (art === 'ueberweisung') {
        teil.querySelectorAll('.ph-af-ueb').forEach(function (z) {
          var fach = wert(z.querySelector('[name="fachrichtung"]'));
          if (fach) d.anliegen.push({art: 'ueberweisung', fachrichtung: fach, grund: wert(z.querySelector('[name="grund"]')), abgabe: 'abholen'});
        });
      } else {
        d.anliegen.push({art: 'sonstiges', nachricht: wert(teil.querySelector('[name="nachricht"]'))});
      }
    });
    return d;
  }

  /** Liste mit Zeilen zum Hinzufügen und Entfernen (Medikamente, Überweisungen); data-max = höchstens so viele Zeilen. */
  function liste(teil) {
    var box = teil.querySelector('.ph-af-liste');
    var plus = teil.querySelector('.ph-af-plus');
    if (!box || !plus) return function () {};
    var max = parseInt(box.getAttribute('data-max'), 10) || 10;
    var muster = box.querySelector('.ph-af-zeile').cloneNode(true);     // vor der Sprachwahl: eine Kopie von später stünde schon übersetzt da
    var pruefen = function () {
      var z = box.querySelectorAll('.ph-af-zeile');
      z.forEach(function (x, i) { x.querySelector('.ph-af-weg').hidden = z.length < 2; x.querySelector('input').required = i === 0; });
      plus.hidden = z.length >= max;
    };
    plus.addEventListener('click', function () {
      var neu = muster.cloneNode(true);
      neu.querySelectorAll('input').forEach(function (i) { i.value = ''; });
      box.appendChild(neu);
      pruefen();
      neu.querySelector('input').focus();
    });
    box.addEventListener('click', function (e) {
      var weg = e.target.closest('.ph-af-weg');
      if (weg) { weg.closest('.ph-af-zeile').remove(); pruefen(); }
    });
    pruefen();
    return function () {
      box.querySelectorAll('.ph-af-zeile').forEach(function (z, i) { if (i > 0) z.remove(); });
      box.querySelectorAll('input').forEach(function (i) { i.value = ''; });
      pruefen();
    };
  }

  // ---- Urlaub (ab 0.14.0): steht oben im Formular und in der Bestätigung, solange die Praxis mehrere Tage zu ist oder das in höchstens drei Tagen beginnt ----
  var URLAUB_VORHER = 3;
  var WOCHENTAGE = ['Sonntag', 'Montag', 'Dienstag', 'Mittwoch', 'Donnerstag', 'Freitag', 'Samstag'];
  var WERKTAG = /[^.!?]*\bnächste[nr]? (?:Werktag|Arbeitstag|Praxistag|Öffnungstag)[^.!?]*[.!?]/i;
  function tagPlus(iso, n) {
    var t = iso.split('-'), d = new Date(Number(t[0]), Number(t[1]) - 1, Number(t[2]) + n);
    return d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0');
  }
  function tageZahl(von, bis) { var n = 1; for (var d = von; d < bis && n < 400; d = tagPlus(d, 1)) n++; return n; }
  // Krankschreibung: gleich Angaben::AU_ZURUECK und AU_TAGE im Kalender (Test)
  var AU_VOR = 3, AU_TAGE = 14;
  /**
   * Tag im Kalender der Krankschreibung angetippt. w = {von, bis} oder leer, d = der Tag, termin = Tag des Termins.
   * Nach dem Termin kann sie nur enden, nie beginnen: Solche Tage sind immer der letzte; ohne ersten Tag gilt sie ab dem Termin.
   */
  function auWahl(w, d, termin) {
    var eins = {von: d, bis: d}, passt = function (von, bis) { return bis <= tagPlus(von, AU_TAGE - 1); };
    if (d > termin) { var von = w.von || termin; return passt(von, d) ? {von: von, bis: d} : w; }
    if (!w.von) return eins;
    if (w.bis > termin) return d !== w.von && passt(d, w.bis) ? {von: d, bis: w.bis} : eins;      // der letzte Tag steht schon: neuer erster Tag
    return w.von === w.bis && d > w.von ? {von: w.von, bis: d} : eins;
  }
  function wochentag(iso) { var t = iso.split('-'); return new Date(Number(t[0]), Number(t[1]) - 1, Number(t[2])).getDay(); }
  function tagText(iso, jahr) { var t = iso.split('-'); return t[2] + '.' + t[1] + '.' + (jahr ? t[0] : ''); }
  /** data-pausen und heutiges Datum → {satz, praxen: [[Name, Telefon]], melden} oder null. melden = '' heißt: Vorher ist noch ein Praxistag, der gewohnte Satz stimmt. */
  function urlaub(daten, heute) {
    var liste = daten && Array.isArray(daten.p) ? daten.p : [], p = null;
    liste.forEach(function (x) { if (!p && heute <= x.bis && tagPlus(heute, URLAUB_VORHER) >= x.von) p = x; });
    if (!p) return null;
    var offen = String(daten.offen || ''), zu = daten.zu || [], auf = daten.auf || [];
    var istOffen = function (d) { return !(d >= p.von && d <= p.bis) && zu.indexOf(d) < 0 && (auf.indexOf(d) >= 0 || offen.indexOf(String(wochentag(d) || 7)) >= 0); };
    var naechster = '';
    for (var d = tagPlus(heute, 1), i = 0; offen !== '' && i < 200 && naechster === ''; d = tagPlus(d, 1), i++) if (istOffen(d)) naechster = d;
    var melden = '';
    if (naechster > p.bis) melden = 'Wir melden uns ab ' + WOCHENTAGE[wochentag(naechster)] + ', ' + (naechster.slice(0, 4) === heute.slice(0, 4) ? tagText(naechster) : tagText(naechster, true) + '.');
    else if (naechster === '' && heute >= p.von) melden = p.u ? 'Wir melden uns nach unserem Urlaub.' : 'Wir melden uns, sobald die Praxis wieder geöffnet ist.';
    var tag = heute < p.von ? p.von : heute, v = (p.v || []).filter(function (x) { return x.bis >= tag; })[0];
    return {satz: (p.u ? 'Wir sind' : 'Die Praxis ist') + ' vom ' + tagText(p.von, p.von.slice(0, 4) !== p.bis.slice(0, 4)) + ' bis ' + tagText(p.bis, true) + (p.u ? ' im Urlaub.' : ' geschlossen.'), praxen: v ? v.p : [], melden: melden};
  }
  /** Satz zur Antwortzeit („nächster Werktag“) durch den Tag ersetzen, ab dem sich die Praxis meldet; fehlt er im eigenen Text, dahinter ergänzen. */
  function antwortSatz(text, melden) {
    if (!melden || text.indexOf(melden) >= 0) return text;
    return WERKTAG.test(text) ? text.replace(WERKTAG, function (s) { return (/^\s/.test(s) ? ' ' : '') + melden; }) : (text + ' ' + melden).trim();
  }
  function urlaubFuellen(kasten, u) {
    kasten.textContent = '';
    var zeile = function (art, text) { var e = document.createElement(art); e.textContent = text; kasten.appendChild(e); return e; };
    zeile('strong', u.satz);
    var z = zeile('span', 'Dringend: ' + (u.praxen.length ? 'Vertretung ' : ''));
    (u.praxen.length ? u.praxen : [['ärztlicher Bereitschaftsdienst', '116117']]).forEach(function (p, i) {
      z.appendChild(document.createTextNode((i ? '; ' : '') + p[0] + (p[1] ? ', Telefon ' : '')));
      if (!p[1]) return;
      var a = document.createElement('a');
      a.href = 'tel:' + String(p[1]).replace(/[^0-9+]/g, '');
      a.textContent = p[1] === '116117' ? '116 117' : p[1];
      z.appendChild(a);
    });
    if (u.melden) zeile('span', u.melden);
    kasten.hidden = false;
  }
  function urlaubZeigen(box) {
    var kasten = box.querySelector('.ph-af-urlaub[data-pausen]');
    if (!kasten) return;
    var daten, d = new Date();
    try { daten = JSON.parse(kasten.getAttribute('data-pausen') || '{}'); } catch (e) { return; }
    var u = urlaub(daten, d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0'));
    if (!u) return;
    urlaubFuellen(kasten, u);
    var hinweis = box.querySelector('.ph-af-hinweis'), fertig = box.querySelector('.ph-af-fertig strong');
    if (hinweis) hinweis.textContent = antwortSatz(hinweis.textContent, u.melden);
    if (fertig) {
      var unten = document.createElement('div');
      unten.className = 'ph-af-urlaub';
      fertig.insertAdjacentElement('afterend', unten);
      urlaubFuellen(unten, u);
    }
  }

  /** So lange nach dem Absenden bleiben Name, Geburtsdatum und Telefon für ein weiteres Anliegen stehen (Millisekunden). */
  var VERGESSEN_NACH = 120000;

  /** Der Server gibt die Formulare gesperrt aus; erst wenn das Skript das Absenden übernommen hat, lassen sie sich ausfüllen. */
  function freigeben(box, form, knopf) {
    var sperre = form.querySelector('.ph-af-sperre');
    if (sperre) sperre.disabled = false;
    box.querySelectorAll('input[name="art"]').forEach(function (c) { c.disabled = false; });
    knopf.disabled = false;
  }

  function einrichten(box) {
    urlaubZeigen(box);
    var form = box.querySelector('form.ph-af');
    if (!form) return;
    var status = box.querySelector('.ph-af-status');
    var fertig = box.querySelector('.ph-af-fertig');
    var knopf = form.querySelector('.ph-af-senden');
    var route = box.getAttribute('data-route') || '';
    var schluessel = box.getAttribute('data-schluessel') || '';
    var ticket = null;
    var aufgabe = null;
    if (!krypto || !krypto.subtle) {
      status.textContent = 'Ihr Browser kann die Anfrage nicht verschlüsseln. Bitte einen aktuellen Browser verwenden oder rufen Sie uns an.';
      knopf.disabled = true;
      return;
    }
    var heute = new Date();
    var geb = form.elements.geburtsdatum;
    if (geb) geb.max = heute.getFullYear() + '-' + String(heute.getMonth() + 1).padStart(2, '0') + '-' + String(heute.getDate()).padStart(2, '0');

    // Anliegen: nur die Teile der angekreuzten Kacheln sind sichtbar und zählen bei der Prüfung; ohne Wahl nur die Kacheln.
    var umschalten = function () {
      var arten = gewaehlt(box);
      form.querySelectorAll('.ph-af-teil').forEach(function (t) { var an = arten.indexOf(t.getAttribute('data-art')) >= 0; t.hidden = !an; t.disabled = !an; });
      form.hidden = arten.length === 0 || !fertig.hidden;
      box.querySelectorAll('.ph-af-kachel input').forEach(function (c) { c.closest('.ph-af-kachel').classList.toggle('ph-af-an', c.checked); });
      var n = arten.length;
      knopf.textContent = n > 1 ? textAus(box, 'mehrere', '{n} Anliegen senden').split('{n}').join(String(n)) : textAus(box, 'senden', 'Anfrage senden');
    };
    box.querySelectorAll('input[name="art"]').forEach(function (c) { c.addEventListener('change', umschalten); });
    var leeren = [];
    form.querySelectorAll('.ph-af-teil').forEach(function (t) { leeren.push(liste(t)); });

    // Nur die Anliegen leeren (Name, Geburtsdatum, Telefon und Einwilligung bleiben für ein weiteres Anliegen).
    var anliegenLeeren = function () {
      box.querySelectorAll('input[name="art"]').forEach(function (c) { c.checked = box.querySelector('.ph-af-einzeln') ? c.checked : false; });
      leeren.forEach(function (f) { f(); });
      form.querySelectorAll('.ph-af-teil textarea').forEach(function (t) { t.value = ''; t.dispatchEvent(new Event('input')); });
      form.querySelectorAll('.ph-af-wahl').forEach(function (w) { var r = w.querySelector('input[type="radio"]'); if (r) r.checked = true; });
    };
    umschalten();
    var notfallfrage = sonstigesWachen(box);
    // Alles vergessen, auch Name, Geburtsdatum und Telefon.
    var uhr = null;
    var vergessen = function () {
      clearTimeout(uhr);
      anliegenLeeren();
      form.reset();
      fertig.hidden = true;
      fertig.querySelector('.ph-af-nummer').textContent = '';
      status.textContent = '';
      umschalten();
    };

    // Ticket und Rechenaufgabe beim ersten Antippen holen bzw. rechnen (läuft, während das Formular ausgefüllt wird).
    var vorbereiten = function () {
      if (aufgabe) return aufgabe;
      aufgabe = fetch(route + '/anfrage/ticket', {credentials: 'omit', cache: 'no-store'})
        .then(function (r) { return r.json().then(function (j) { if (!r.ok || !j.ok) throw new Error(j.message || 'Die Online-Anfrage ist gerade nicht erreichbar.'); return j; }); })
        .then(function (j) { ticket = j.ticket; return rechnen(j.ticket, j.bits); });
      aufgabe.catch(function () { aufgabe = null; });
      return aufgabe;
    };
    form.addEventListener('focusin', vorbereiten);
    box.querySelectorAll('input[name="art"]').forEach(function (c) { c.addEventListener('change', function () { vorbereiten(); }); });

    form.addEventListener('submit', async function (e) {
      e.preventDefault();
      var arten = gewaehlt(box);
      if (!arten.length) { status.textContent = textAus(box, 'wahl', 'Bitte oben mindestens ein Anliegen ankreuzen.'); return; }
      if (notfallfrage()) { status.textContent = 'Bitte zuerst die Frage oben beantworten.'; return; }
      if (!form.reportValidity()) return;
      knopf.disabled = true;
      status.textContent = 'Wird verschlüsselt und gesendet …';
      try {
        var zahl = await vorbereiten();
        var paket = await verschluesseln(datenAus(form, arten), schluessel);
        var r = await fetch(route + '/anfrage', {method: 'POST', credentials: 'omit', headers: {'Content-Type': 'application/json'},
          body: JSON.stringify({ticket: ticket, zahl: zahl, webseite: form.elements.webseite.value, paket: paket})});
        var j = await r.json().catch(function () { return {}; });
        if (!r.ok || !j.ok) throw new Error(j.message || textAus(box, 'fehler', 'Die Anfrage ließ sich nicht senden. Bitte erneut versuchen oder rufen Sie uns an.'));
        anliegenLeeren();
        status.textContent = '';
        fertig.querySelector('.ph-af-nummer').textContent = String(j.nummer || '');
        fertig.hidden = false;
        umschalten();
        fertig.focus();
        clearTimeout(uhr);
        uhr = setTimeout(vergessen, VERGESSEN_NACH);
      } catch (err) {
        status.textContent = err.message;
      } finally {
        knopf.disabled = false;
        aufgabe = null;          // Ticket gilt nur einmal: für die nächste Anfrage neu holen
        ticket = null;
      }
    });
    box.querySelector('.ph-af-neu').addEventListener('click', function () {
      clearTimeout(uhr);
      fertig.hidden = true;
      umschalten();
      var k = box.querySelector('.ph-af-kachel input');
      if (k) k.focus();
    });
    // Fenster geschlossen oder Seite verlassen: alles vergessen (sonst stünden die Angaben nach „Zurück“ noch da, auch für die nächste Person).
    var fenster = box.closest('dialog');
    if (fenster) fenster.addEventListener('close', vergessen);
    window.addEventListener('pagehide', vergessen);
    freigeben(box, form, knopf);
  }


  // ---- Bewerbung (ab 0.11.0): PDFs mit einem Zufallsschlüssel (AES-256-GCM, je Datei eigener IV), Angaben und Schlüssel mit dem Schlüssel der Praxis ----
  var BW_INFO = 'praxisherz-bewerbung-v1';
  var BW_INFO2 = 'praxisherz-bewerbung-v2';
  var BW_DATEI = 'praxisherz-bewerbung-datei-v1';
  var BW_MAX = 5242880;
  var BW_TEIL = 1048576;

  /** Dateien und Angaben verschlüsseln: {paket, dateien: [Uint8Array (Geheimtext + Etikett)]}. Gleiche Zusatzdaten wie Bewerbungen::datei im Modul. */
  async function bewerbungVerschluesseln(angaben, dateien, schluessel) {
    var s = krypto.subtle;
    var k = krypto.getRandomValues(new Uint8Array(32));
    var aes = await s.importKey('raw', k, {name: 'AES-GCM'}, false, ['encrypt']);
    var meta = [];
    var geheim = [];
    for (var i = 0; i < dateien.length; i++) {
      var iv = krypto.getRandomValues(new Uint8Array(12));
      var inhalt = dateien[i].inhalt;
      geheim.push(new Uint8Array(await s.encrypt({name: 'AES-GCM', iv: iv, additionalData: kodierer.encode(BW_DATEI + '|' + i)}, aes, inhalt)));
      meta.push({name: dateien[i].name, iv: b64(iv), groesse: inhalt.length});
    }
    var daten = Object.assign({}, angaben, {k: b64(k), dateien: meta});
    var paket = await verschluesseln(daten, schluessel, BW_INFO, BW_INFO2);
    k.fill(0);
    return {paket: paket, dateien: geheim};
  }

  /** Internetadressen; dieselben Regeln und Bereinigung wie Verdacht::hatLink im Modul Personal (Beispiele für beide: tests/links.json dort). */
  var LINK = /(?:h(?:tt|xx)ps?|ftp)\s*:\s*\/|www\s*\.\s*[\p{L}\p{N}]|(?:^|[^\p{N}.])\p{N}{1,3}(?:\.\p{N}{1,3}){3}(?::\p{N}{1,5})?\//iu;
  var ADRESSE = /[\p{L}\p{N}-]\.(?:me|to|in|it|is|am|so|us|be|es|pro|name|gg|gl|page)\/|[\p{L}\p{N}-]\.(?:(?:com|net|org)(?![\p{Ll}\p{N}])|(?:COM|NET|ORG|Com|Net|Org)(?![\p{L}\p{N}]))|(?:^|[^\p{L}\p{N}-])(?!(?:[Ee]vtl|[Gg]gf|[Bb]zw|[Uu]sw|[Ee]tc|[Ii]nkl|[Ee]xkl|[Bb]spw|[Mm]ax|[Mm]in|[Ss]og|[Tt]el|[Vv]gl|[Gg]eb|[Pp]rof|[Mm]ed|[Dd]ent|[Rr]er|[Nn]at)\.)[\p{L}\p{N}-]{3,}\.(?:(?:de|at|ch|eu|info|biz|io|ru|cn|xyz|top|shop|online|site|website|club|link|click|app|store|blog|icu|vip|cc|tv|co|ly|me|uk|fr|pl|nl|cz|dev|agency|live|digital|cloud|tech|space|fun|world|today|news|media|social|jobs|gmbh|berlin|bayern|hamburg|xn--[a-z0-9]{2,})(?![\p{Ll}\p{N}])|(?:DE|AT|CH|EU)(?![\p{L}\p{N}-]))/u;
  var GETRENNT = /(?:\s*\.\s+|\s+\.\s*|\s+(?:[Dd]ot|DOT|[Pp]unkt|PUNKT)\s+)(?=(?:com|net|org|eu|ch|de(?!\s+\p{Lu})|at(?!\s+\p{L}))(?![\p{L}\p{N}]))/gu;
  function hatLink(t) {
    t = String(t).replace(/[\p{Cf}\p{Mn}]/gu, '').replace(/\s+/g, ' ').replace(/[\u3002\u2024\uFF61]/g, '.')
      .replace(/[\uFF01-\uFF5E]/g, function (z) { return String.fromCharCode(z.charCodeAt(0) - 0xFEE0); })
      .replace(/\s*[\[(]\s*(?:\.|dot|punkt)\s*[\])]\s*/gi, '.').replace(GETRENNT, '.');
    return LINK.test(t) || ADRESSE.test(t);
  }

  /** Angaben des Formulars; Felder, die es nicht gibt, fehlen. platz '' = Stelle, sonst Lehrplatz. */
  function bewerbungAngaben(form, stelle, platz) {
    var d = {stelle: platz ? 0 : stelle, platz: platz, einwilligung: !!form.elements.einwilligung.checked};
    ['vorname', 'nachname', 'email', 'telefon', 'nachricht', 'uni', 'semester', 'adresse', 'ziele', 'zeitraum', 'fach', 'ab', 'umfang'].forEach(function (n) {
      var x = form.elements[n];
      if (x && typeof x.value === 'string') d[n] = x.value.trim();
    });
    ['famulatur', 'monate'].forEach(function (n) { var x = form.elements[n]; if (x && /^[0-9]+$/.test(x.value)) d[n] = parseInt(x.value, 10); });
    if (platz) d.wochen = Array.prototype.map.call(form.querySelectorAll('input[name="wochen"]:checked'), function (x) { return x.value; });
    return d;
  }

  function bewerbungEinrichten(box) {
    var form = box.querySelector('form.ph-bw');
    if (!form) return;
    var status = form.querySelector('.ph-af-status');
    var knopf = form.querySelector('.ph-af-senden');
    var fort = form.querySelector('.ph-bw-fort');
    var liste = form.querySelector('.ph-bw-liste');
    var fertig = box.querySelector('.ph-af-fertig');
    var route = box.getAttribute('data-route') || '';
    var schluessel = box.getAttribute('data-schluessel') || '';
    var stelle = parseInt(box.getAttribute('data-stelle'), 10) || 0;
    var platz = box.getAttribute('data-platz') || '';
    var wahl = form.elements.dateien;
    // Meldung direkt am Feld (Internetadresse, keine Woche gewählt)
    var melden = function (feld, text) {
      var ende = feld.tagName === 'FIELDSET' ? feld : feld.nextElementSibling;
      var m = feld.tagName === 'FIELDSET' ? feld.querySelector('.ph-bw-fehler') : (ende && ende.classList.contains('ph-bw-fehler') ? ende : null);
      if (!text) { if (m) m.remove(); feld.removeAttribute('aria-invalid'); feld.removeAttribute('aria-describedby'); return; }
      if (!m) {
        m = document.createElement('p');
        m.className = 'ph-bw-fehler';
        m.setAttribute('role', 'alert');
        m.id = (feld.id || 'ph-bw-wochen') + '-fehler';
        if (feld.tagName === 'FIELDSET') feld.appendChild(m); else feld.insertAdjacentElement('afterend', m);
        feld.setAttribute('aria-invalid', 'true');
        feld.setAttribute('aria-describedby', m.id);
      }
      m.textContent = text;
    };
    var textfelder = Array.prototype.filter.call(form.querySelectorAll('input:not([type]), input[type="tel"], textarea'), function (x) { return x.name !== 'webseite'; });
    var linkPruefen = function (x) { var l = hatLink(x.value); melden(x, l ? textAus(box, 'link', 'Bitte ohne Internetadressen.') : ''); return !l; };
    textfelder.forEach(function (x) {
      x.addEventListener('change', function () { linkPruefen(x); });
      x.addEventListener('input', function () { if (x.getAttribute('aria-invalid')) linkPruefen(x); });
    });
    var gruppe = form.querySelector('.ph-bw-gruppe');
    var hoechstens = gruppe ? parseInt(gruppe.getAttribute('data-hoechstens'), 10) || 60 : 0;
    var zuViele = function () { return gruppe.querySelectorAll('input:checked').length > hoechstens ? textAus(box, 'wochenviele', 'Bitte höchstens {zahl} Wochen wählen.').replace('{zahl}', hoechstens) : ''; };
    if (gruppe) gruppe.addEventListener('change', function () { melden(gruppe, zuViele()); });
    /** Erstes Feld mit Meldung oder null. */
    var falsches = function () {
      var erstes = null;
      textfelder.forEach(function (x) { if (!linkPruefen(x) && !erstes) erstes = x; });
      if (gruppe && !gruppe.querySelector('input:checked')) { melden(gruppe, textAus(box, 'woche', 'Bitte mindestens eine Woche wählen.')); erstes = erstes || gruppe.querySelector('input'); }
      else if (gruppe && zuViele()) { melden(gruppe, zuViele()); erstes = erstes || gruppe.querySelector('input:checked'); }
      return erstes;
    };
    if (!krypto || !krypto.subtle) {
      status.textContent = 'Ihr Browser kann die Bewerbung nicht verschlüsseln. Bitte einen aktuellen Browser verwenden oder per E-Mail bewerben.';
      knopf.disabled = true;
      return;
    }
    var aufgabe = null;
    var ticket = null;
    var vorbereiten = function () {
      if (aufgabe) return aufgabe;
      aufgabe = fetch(route + '/bewerbung/ticket', {credentials: 'omit', cache: 'no-store'})
        .then(function (r) { return r.json().then(function (j) { if (!r.ok || !j.ok) throw new Error(j.message || 'Das Formular ist gerade nicht erreichbar.'); return j; }); })
        .then(function (j) { ticket = j.ticket; return rechnen(j.ticket, j.bits); });
      aufgabe.catch(function () { aufgabe = null; });
      return aufgabe;
    };
    form.addEventListener('focusin', vorbereiten);
    var gewaehlteDateien = function () { return Array.prototype.slice.call(wahl.files || []); };
    wahl.addEventListener('change', function () {
      liste.textContent = '';
      gewaehlteDateien().forEach(function (f) {
        var li = document.createElement('li');
        var n = document.createElement('span'); n.textContent = f.name;
        var g = document.createElement('span'); g.textContent = (f.size / 1048576).toFixed(1).replace('.', ',') + ' MB';
        li.appendChild(n); li.appendChild(g); liste.appendChild(li);
      });
      liste.hidden = !liste.children.length;
    });
    var senden = function (pfad, daten) {
      return fetch(route + pfad, {method: 'POST', credentials: 'omit', headers: {'Content-Type': 'application/json'}, body: JSON.stringify(daten)})
        .then(function (r) { return r.json().catch(function () { return {}; }).then(function (j) { if (!r.ok || !j.ok) throw new Error(j.message || textAus(box, 'fehler', 'Die Bewerbung ließ sich nicht senden. Bitte erneut versuchen.')); return j; }); });
    };
    form.addEventListener('submit', async function (e) {
      e.preventDefault();
      if (!form.reportValidity()) return;
      var falsch = falsches();
      if (falsch) { falsch.focus(); return; }
      var dateien = gewaehlteDateien();
      if (dateien.length > 3) { status.textContent = 'Bitte höchstens 3 PDF-Dateien wählen (z. B. Lebenslauf und Zeugnisse zusammengefasst).'; return; }
      var linkName = dateien.filter(function (f) { return hatLink(f.name.replace(/\.pdf$/i, '')); })[0];
      if (linkName) { status.textContent = textAus(box, 'dateilink', 'Bitte die Datei umbenennen, der Name sieht wie eine Internetadresse aus:') + ' „' + linkName.name + '“'; wahl.focus(); return; }
      knopf.disabled = true;
      status.textContent = 'Wird verschlüsselt …';
      try {
        var gelesen = [];
        for (var i = 0; i < dateien.length; i++) {
          if (dateien[i].size > BW_MAX) throw new Error('„' + dateien[i].name + '“ ist größer als 5 MB.');
          var inhalt = new Uint8Array(await dateien[i].arrayBuffer());
          if (inhalt.length < 5 || String.fromCharCode(inhalt[0], inhalt[1], inhalt[2], inhalt[3], inhalt[4]) !== '%PDF-') throw new Error('„' + dateien[i].name + '“ ist keine PDF-Datei.');
          gelesen.push({name: dateien[i].name.replace(/\.pdf$/i, '').slice(0, 100), inhalt: inhalt});
        }
        var v = await bewerbungVerschluesseln(bewerbungAngaben(form, stelle, platz), gelesen, schluessel);
        var zahl = await vorbereiten();
        var teile = v.dateien.map(function (d) { return Math.ceil(d.length / BW_TEIL); });
        var start = await senden('/bewerbung', {ticket: ticket, zahl: zahl, webseite: form.elements.webseite.value, paket: v.paket, teile: teile});
        var gesamt = teile.reduce(function (a, b) { return a + b; }, 0) + 1;
        var schon = 0;
        fort.hidden = false;
        fort.value = 0;
        for (var d = 0; d < v.dateien.length; d++) {
          for (var t = 0; t < teile[d]; t++) {
            status.textContent = 'Wird hochgeladen … (' + (schon + 1) + ' von ' + gesamt + ')';
            await senden('/bewerbung/teil', {id: start.id, token: start.token, datei: d, teil: t, daten: b64(v.dateien[d].subarray(t * BW_TEIL, (t + 1) * BW_TEIL))});
            schon++;
            fort.value = Math.round(schon / gesamt * 100);
          }
        }
        await senden('/bewerbung/fertig', {id: start.id, token: start.token});
        fort.value = 100;
        form.reset();
        liste.textContent = '';
        liste.hidden = true;
        form.hidden = true;
        status.textContent = '';
        fertig.hidden = false;
        fertig.focus();
      } catch (err) {
        status.textContent = err.message;
        fort.hidden = true;
      } finally {
        knopf.disabled = false;
        aufgabe = null;
        ticket = null;
      }
    });
    window.addEventListener('pagehide', function () { form.reset(); liste.textContent = ''; liste.hidden = true; });
    freigeben(box, form, knopf);
  }

  // ---- Akuttermin (ab 0.16.0) ------------------------------------------------------------------------------------------------
  // Drei Schritte: Worum geht es? – Zeit wählen – Für wen? Freie Zeiten, Anlässe und Wörter kommen frisch vom Plugin (nie aus der Seite, die kann alt sein).
  // Was jemand tippt, bleibt bis zum Buchen im Browser und geht dann nur verschlüsselt hinaus, immer gleich lang.
  var TERMIN_INFO = 'praxisherz-termin-v1';
  var TERMIN_INFO2 = 'praxisherz-termin-v2';
  var TERMIN_STUFE = [8192];
  var TERMIN_NEU = 60000;        // so oft werden die freien Zeiten neu geladen
  var BEHALTEN = 600000;         // so lange gelten sie weiter, wenn das Nachladen nicht klappt; ob die Zeit noch frei ist, entscheidet sich ohnehin erst beim Buchen
  var TERMIN_WARTEN = 4400;      // jünger nimmt das Plugin ein Ticket nicht an
  var MONATE = ['Januar', 'Februar', 'März', 'April', 'Mai', 'Juni', 'Juli', 'August', 'September', 'Oktober', 'November', 'Dezember'];
  /** Symbole der Anlässe (Namen und Pfade wie core/php/Symbole.php, Test). Unbekannte Namen: kein Symbol. */
  var ANLASS_SYMBOLE = {
    virus: '<circle cx="12" cy="12" r="5"/><path d="M12 2v5M12 17v5M2 12h5M17 12h5M5 5l3.5 3.5M15.5 15.5L19 19M19 5l-3.5 3.5M8.5 15.5L5 19"/>',
    schmerz: '<path d="M13 2L4 14h7l-1 8 9-12h-7z"/>',
    thermometer: '<path d="M10 14V5a2 2 0 014 0v9a4 4 0 11-4 0z"/><path d="M12 9v7"/>',
    magen: '<path d="M9 3v4c0 2 1 3 3 3h2c3 0 6 2.5 6 6s-3 5-7 5c-5 0-8-3-8-7 0-1.5.5-3 1-4"/>',
    knochen: '<path d="M8.5 15.5l7-7"/><circle cx="16" cy="6" r="2"/><circle cx="18" cy="8" r="2"/><circle cx="6" cy="16" r="2"/><circle cx="8" cy="18" r="2"/>',
    gehirn: '<path d="M12 5a3 3 0 00-5-1 3 3 0 00-3 4 3 3 0 000 5 3 3 0 003 5 3 3 0 005 1z"/><path d="M12 5a3 3 0 015-1 3 3 0 013 4 3 3 0 010 5 3 3 0 01-3 5 3 3 0 01-5 1z"/><path d="M12 5v14"/>',
    harnblase: '<path d="M5 3c0 3 .8 4.5 2.5 5.5"/><path d="M19 3c0 3-.8 4.5-2.5 5.5"/><path d="M12 7.5c-4.5 0-7 2.5-7 5.5 0 3.2 3 5.2 5.5 6V21h3v-2c2.5-.8 5.5-2.8 5.5-6 0-3-2.5-5.5-7-5.5z"/>',
    puls: '<path d="M3 12h4l2-5 4 10 2-5h6"/>',
    schutz: '<path d="M12 3l8 3v6c0 5-3.5 8-8 9-4.5-1-8-4-8-9V6z"/><path d="M9 12l2 2 4-4"/>',
    ansehen: '<path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/>',
    pflaster: '<rect x="2" y="7.5" width="20" height="9" rx="4.5" transform="rotate(-45 12 12)"/><path d="M12 10h.01M14 12h.01M10 12h.01M12 14h.01"/>',
    notiz: '<path d="M4 5h16v11H9l-5 4z"/>',
    lunge: '<path d="M12 3v8M12 8l-3 3M12 8l3 3"/><path d="M8.5 7C5.5 7 4 11 4 16c0 2 1 3 2.5 3S9 18 9 16V9"/><path d="M15.5 7c3 0 4.5 4 4.5 9 0 2-1 3-2.5 3S15 18 15 16V9"/>',
    tropfen: '<path d="M12 3c3 4 6 7.5 6 11a6 6 0 01-12 0c0-3.5 3-7 6-11z"/>',
    tablette: '<path d="M10.5 3.5a5 5 0 017 7l-7 7a5 5 0 01-7-7z"/><path d="M9 9l6 6"/>',
    spritze: '<path d="M18 3l3 3M19.5 4.5L16 8"/><path d="M16 8l-9 9-3 1 1-3 9-9z"/><path d="M12 8l4 4M9 11l2 2"/>',
    kind: '<circle cx="12" cy="5" r="2.5"/><path d="M12 8v7M8 10l4 2 4-2M10 21l2-6 2 6"/>',
    info: '<circle cx="12" cy="12" r="9"/><path d="M12 11v6M12 7.5h.01"/>',
    telefon: '<path d="M5 4h4l2 5-3 2a12 12 0 006 6l2-3 5 2v4a2 2 0 01-2 2A16 16 0 013 6a2 2 0 012-2"/>'
  };

  // Wortsuche: einfach, vorhersehbar, ohne Fremddienst. Findet sie nichts, heißt das nie „kein Notfall“; die 112 steht deshalb in jedem Schritt oben.
  var FUELL = ' ich hab habe haben hat bin ist sind war was mein meine meinen meiner der die das den dem des ein eine einen einer und oder mit im in am an auf bei beim seit sehr mir mich es mag ';
  var OHNE = ' etwas anderes akutes kleine ';     // Wörter aus Namen von Anlässen, die nichts sagen
  function norm(s) {
    s = String(s || '').toLowerCase().replace(/ä/g, 'ae').replace(/ö/g, 'oe').replace(/ü/g, 'ue').replace(/ß/g, 'ss');
    if (s.normalize) s = s.normalize('NFD').replace(/[\u0300-\u036f]/g, '');
    return s.replace(/[^a-z0-9]+/g, ' ').trim();
  }
  function worte(s) { return norm(s).split(' ').filter(function (w) { return w !== '' && FUELL.indexOf(' ' + w + ' ') < 0; }); }
  /** Höchstens ein Tippfehler: ein Buchstabe falsch, zu viel, zu wenig oder zwei vertauscht. */
  function fastGleich(a, b) {
    if (Math.abs(a.length - b.length) > 1) return false;
    var i = 0, x = a.length - 1, y = b.length - 1;
    while (i <= x && i <= y && a[i] === b[i]) i++;
    while (x >= i && y >= i && a[x] === b[y]) { x--; y--; }
    if (x - i <= 0 && y - i <= 0) return true;
    return x - i === 1 && y - i === 1 && a[i] === b[y] && a[x] === b[i];
  }
  /** Punkte, wie gut das getippte Wort e zum Schlagwort w passt (0 = gar nicht). streng: Notfall- und Krisenwörter, die nicht schon bei „sch…“ kommen sollen. */
  function passt(e, w, streng) {
    if (e === w) return 6;
    if (w.length < 4) return 0;                                                          // kurze Wörter (Ohr, Arm) nur ganz
    if (e.length > w.length && w.length >= 5 && e.slice(-w.length) === w) return 5;      // Reizhusten
    if (w.length >= 5 && e.indexOf(w) === 0) return 4;                                   // Brustschmerzen
    if (!streng && e.length >= 6 && w.slice(-e.length) === e) return 3;                  // Ausschlag (Hautausschlag)
    if (e.length >= (streng ? 7 : 3) && w.indexOf(e) === 0) return 4;                    // noch beim Tippen
    if (e.length >= 6 && w.length >= 6 && fastGleich(e, w)) return 2;
    return 0;
  }
  /** Punkte für einen Eintrag der Liste: Jedes seiner Wörter muss vorkommen. Zusammen- und getrennt Geschriebenes gilt gleich („brust schmerzen“). */
  function treffer(getippt, eintrag, streng) {
    var soll = worte(eintrag), punkte = soll.length ? 9 : 0;
    soll.forEach(function (w) {
      var best = 0;
      getippt.forEach(function (e, i) {
        best = Math.max(best, passt(e, w, streng), i > 0 ? passt(getippt[i - 1] + e, w, streng) : 0);
      });
      punkte = Math.min(punkte, best);
    });
    return punkte;
  }
  function trifftEine(getippt, liste, streng) {
    return (liste || []).filter(function (x) { return treffer(getippt, x, streng) > 0; });
  }
  /** Getippten Text gegen die Listen: {notfall: [Einträge], krise: [Einträge], vorschlaege: höchstens drei {art, id, name}}. */
  function wortsuche(text, daten) {
    var g = worte(text), o = {notfall: trifftEine(g, daten.notfall, true), krise: trifftEine(g, daten.krise, true), vorschlaege: []};
    if (norm(text).replace(/ /g, '').length < 3) return o;
    var liste = [];
    (daten.anlaesse || []).forEach(function (a, i) {
      var p = 0;
      worte(a.name).filter(function (w) { return OHNE.indexOf(' ' + w + ' ') < 0; }).forEach(function (w) { p = Math.max(p, treffer(g, w, false)); });
      (a.woerter || []).forEach(function (w) { p = Math.max(p, treffer(g, w, false)); });
      if (p) liste.push({p: p, i: i, art: 'anlass', id: a.id, name: a.name});
    });
    liste.sort(function (a, b) { return b.p - a.p || a.i - b.i; });
    var wege = [];
    if (trifftEine(g, daten.rezept, false).length) wege.push({art: 'rezept', name: 'Nur ein Rezept?'});
    if (trifftEine(g, daten.ueberweisung, false).length) wege.push({art: 'ueberweisung', name: 'Nur eine Überweisung?'});
    o.vorschlaege = wege.concat(liste.map(function (x) { return {art: x.art, id: x.id, name: x.name}; })).slice(0, 3);
    return o;
  }

  // Zeiten immer in deutscher Zeit, auch wenn das Gerät anders eingestellt ist.
  var UHR = '\u00a0Uhr';
  var berlin = null;
  function teileZeit(sek) {
    if (!berlin) berlin = new Intl.DateTimeFormat('en-GB', {timeZone: 'Europe/Berlin', year: 'numeric', month: '2-digit', day: '2-digit', hour: '2-digit', minute: '2-digit', hour12: false});
    var o = {};
    berlin.formatToParts(new Date(sek * 1000)).forEach(function (t) { o[t.type] = t.value; });
    return {tag: o.year + '-' + o.month + '-' + o.day, uhr: (o.hour === '24' ? '00' : o.hour) + ':' + o.minute};
  }
  function tagWort(iso, heute) { return iso === heute ? 'heute' : iso === tagPlus(heute, 1) ? 'morgen' : iso === tagPlus(heute, -1) ? 'gestern' : WOCHENTAGE[wochentag(iso)]; }
  function tagLang(iso) { var t = iso.split('-'); return WOCHENTAGE[wochentag(iso)] + ', ' + Number(t[2]) + '. ' + MONATE[Number(t[1]) - 1]; }
  function tagKurz(iso) { return WOCHENTAGE[wochentag(iso)].slice(0, 2) + ' ' + tagText(iso); }
  /** „heute, 10:25 Uhr“, „morgen, 08:10 Uhr“, sonst „Donnerstag, 14.01., 10:05 Uhr“. */
  function wannText(sek, heute) {
    var z = teileZeit(sek), wort = tagWort(z.tag, heute);
    return (wort === 'heute' || wort === 'morgen' ? wort : wort + ', ' + tagText(z.tag)) + ', ' + z.uhr + UHR;
  }
  /** Handynummer in der Form +49170…; '' = keine. Deutsche nur 015, 016, 017 (an Festnetz geht keine SMS). */
  function handyNummer(text) {
    var s = String(text || '').replace(/\(0\)/g, '').replace(/[\s()\/.\-]/g, '');
    if (s.indexOf('00') === 0) s = '+' + s.slice(2); else if (s.indexOf('0') === 0) s = '+49' + s.slice(1);
    if (!/^\+[1-9][0-9]{7,14}$/.test(s)) return '';
    return s.indexOf('+49') === 0 && !/^\+491[567][0-9]{7,9}$/.test(s) ? '' : s;
  }
  /** Geburtsdatum aus drei Feldern als JJJJ-MM-TT; '' = gibt es nicht oder liegt in der Zukunft. */
  function geburtstag(t, m, j, heute) {
    if (!/^[0-9]{1,2}$/.test(t) || !/^[0-9]{1,2}$/.test(m) || !/^[0-9]{4}$/.test(j)) return '';
    var iso = j + '-' + ('0' + m).slice(-2) + '-' + ('0' + t).slice(-2);
    return tagPlus(iso, 0) === iso && iso >= '1900-01-01' && iso <= heute ? iso : '';
  }
  function zufall(n) { return krypto.getRandomValues(new Uint8Array(n)); }
  function kennung() { return Array.prototype.map.call(zufall(16), function (b) { return ('0' + b.toString(16)).slice(-2); }).join(''); }
  function warten(ms) { return new Promise(function (r) { setTimeout(r, ms); }); }
  async function holen(adresse, koerper) {
    var ab = typeof AbortController === 'function' ? new AbortController() : null;
    var uhr = setTimeout(function () { if (ab) ab.abort(); }, 15000);
    try {
      var o = {credentials: 'omit', cache: 'no-store'};
      if (ab) o.signal = ab.signal;
      if (koerper) { o.method = 'POST'; o.headers = {'Content-Type': 'application/json'}; o.body = koerper; }
      var r = await fetch(adresse, o);
      if (r.status !== 200) throw new Error('HTTP ' + r.status);
      return await r.json();
    } finally {
      clearTimeout(uhr);
    }
  }
  /** Ticket mit gelöster Rechenaufgabe; holen() im Voraus, damit beim Buchen niemand wartet. */
  function ticketVorrat(route) {
    var p = null, seit = 0;
    return {
      holen: function () {
        if (p && Date.now() - seit < 6600000) return p;
        seit = Date.now();
        var dies = p = (async function () {
          var j = await holen(route + '/anfrage/ticket'), da = Date.now();
          if (!j.ok) throw new Error('Ticket');
          return {ticket: j.ticket, zahl: await rechnen(j.ticket, j.bits), ab: da + TERMIN_WARTEN};
        })();
        dies.catch(function () { if (p === dies) p = null; });
        return dies;
      },
      weg: function () { p = null; }
    };
  }
  /**
   * Buchung oder Absage senden: 'ok', 'weg' (Zeit vergeben), 'zu' (geht gerade nicht) oder 'unklar' (keine Antwort bekommen, vielleicht doch gespeichert).
   * Wiederholt wird immer mit derselben Kennung: Hat das Plugin sie schon, sagt es nur noch einmal ja. link = linkWert() bei einem Terminlink (ab 0.19.0).
   */
  async function terminSenden(route, vorrat, schluessel, daten, platz, fang, link) {
    var paket = await verschluesseln(daten, schluessel, TERMIN_INFO, TERMIN_INFO2, TERMIN_STUFE);
    var unklar = false, neu = false, netz = 0;
    for (;;) {
      try {
        var t = await vorrat.holen();
        if (t.ab > Date.now()) await warten(t.ab - Date.now());
        if (typeof navigator === 'object' && navigator.onLine === false) throw new Error('offline');      // so geht sicher nichts hinaus: kein „unklar“
      } catch (e) {
        if (++netz > 3) return unklar ? 'unklar' : 'zu';
        await warten(1000 * netz);
        continue;
      }
      var j;
      try {
        j = await holen(route + '/termin', JSON.stringify(Object.assign({ticket: t.ticket, zahl: t.zahl, webseite: fang, buchung: daten.buchung, platz: platz}, link ? {link: link} : {}, paket)));
        if (typeof j.ok !== 'boolean') throw new Error('Antwort');
      } catch (e) {
        unklar = true;
        if (++netz > 3) return 'unklar';
        await warten(1000 * netz);
        continue;
      }
      if (j.ok) { vorrat.weg(); return 'ok'; }
      if (j.grund === 'weg') { vorrat.weg(); return 'weg'; }
      vorrat.weg();
      if (neu) return unklar ? 'unklar' : 'zu';
      neu = true;      // vielleicht war nur das Ticket abgelaufen: still ein neues holen und einmal wiederholen
    }
  }

  function el(art, klasse, text) {
    var e = document.createElement(art);
    if (klasse) e.className = klasse;
    if (text !== undefined) e.textContent = text;
    if (art === 'button') e.type = 'button';
    return e;
  }
  /** Zeichnung aus der festen Tabelle oben (nie aus übertragenen Texten). */
  function symbol(name) {
    var h = el('span', 'ph-t-sym');
    h.setAttribute('aria-hidden', 'true');
    if (Object.prototype.hasOwnProperty.call(ANLASS_SYMBOLE, name)) h.innerHTML = '<svg class="ph-af-sym" viewBox="0 0 24 24" focusable="false">' + ANLASS_SYMBOLE[name] + '</svg>';
    return h;
  }
  function wahlFeld(art, name, wert, klasse) {
    var l = el('label', 'ph-t-wahl' + (klasse ? ' ' + klasse : '')), i = el('input');
    i.type = art; i.name = name; i.value = wert;
    l.appendChild(i);
    return l;
  }
  function anrufTaste(nummer, text, klasse) {
    var a = el('a', klasse);
    a.href = 'tel:' + String(nummer).replace(/[^0-9+]/g, '');
    a.appendChild(symbol('telefon'));
    a.appendChild(el('span', '', text));
    return a;
  }

  /** Freie Zeiten; Fenster und Kurzcode auf derselben Seite fragen nur einmal. */
  var freiMerk = null;
  function freiLaden(route) {
    if (freiMerk && Date.now() - freiMerk.zeit < 3000) return freiMerk.p;
    var p = holen(route + '/termin/frei');
    freiMerk = {zeit: Date.now(), p: p};
    p.then(function (j) { if (j && j.sprachen === true) sprachenZeigen(); }, function () { freiMerk = null; });
    return p;
  }

  // ---- Gemeinsam für das Formular und die Seite hinter dem Link (ab 0.18.0) ----
  /**
   * Freie Zeiten zum Antippen: groß die nächste, darunter die übrigen nach Tagen. ziel wird neu gefüllt (.ph-t-naechster und .ph-t-zeiten, fehlen sie, entstehen
   * sie); nehmen(zeit) nach dem Antippen; jetzt in Sekunden. Rechnet nur mit der geladenen Liste, fragt nie nach. mehr = beim Verschieben: drei Vorschläge.
   */
  function zeitWahl(ziel, zeiten, nehmen, jetzt, mehr) {
    var platz = function (klasse) { return ziel.querySelector('.' + klasse) || ziel.appendChild(el('div', klasse)); };
    var liste = platz('ph-t-zeiten'), h = teileZeit(jetzt).tag;
    zeitGross(ziel.querySelector('.ph-t-naechster') || ziel.insertBefore(el('div', 'ph-t-naechster'), liste), zeiten[0], nehmen, h, mehr ? zeiten : null);
    liste.textContent = '';
    var rest = zeitRest(zeiten, mehr);
    if (rest.length) liste.appendChild(el('p', 'ph-t-frage', 'Andere Zeit'));
    zeitTage(liste, rest, nehmen, h);
  }
  /**
   * Drei Vorschläge zum Verschieben: die nächste Zeit, dann zwei an anderen Tagen, abwechselnd vor- und nachmittags. Auf die andere Tageshälfte warten sie höchstens
   * 14 Tage; fehlen Tage, kommen die nächsten freien Zeiten dazu. Gleich gerechnet wird in Frei::vorschlaege (Modul Kalender). zeiten nach Beginn sortiert.
   */
  function dreiVorschlaege(zeiten) {
    if (!zeiten.length) return [];
    var o = [zeiten[0]], tagVon = function (z) { return teileZeit(z.beginn).tag; };
    while (o.length < 3) {
      var tage = o.map(tagVon), frei = zeiten.filter(function (z) { return tage.indexOf(tagVon(z)) < 0; });
      if (!frei.length) break;
      var wechsel = halbTag(o[o.length - 1]) === 'vor' ? 'nach' : 'vor', bis = tagPlus(tagVon(frei[0]), 14);
      o.push(frei.filter(function (z) { return halbTag(z) === wechsel && tagVon(z) <= bis; })[0] || frei[0]);
    }
    zeiten.forEach(function (z) { if (o.length < 3 && o.indexOf(z) < 0) o.push(z); });
    return [o[0]].concat(o.slice(1).sort(function (a, b) { return a.beginn - b.beginn; }));
  }
  /** Was unter den Vorschlägen noch zur Wahl steht. */
  function zeitRest(zeiten, mehr) { var weg = mehr ? dreiVorschlaege(zeiten) : zeiten.slice(0, 1); return zeiten.filter(function (z) { return weg.indexOf(z) < 0; }); }
  /** Der große Vorschlag; ohne Zeit leer. alle = beim Verschieben: darunter zwei weitere aus dieser Liste. */
  function zeitGross(gross, z, nehmen, h, alle) {
    gross.textContent = '';
    if (!z) return;
    var tag = teileZeit(z.beginn).tag, nimm = el('button', 'ph-t-haupt', 'Diesen nehmen');
    gross.appendChild(el('p', '', 'Ihr nächster freier Termin'));
    gross.appendChild(el('strong', '', wannText(z.beginn, h)));
    if (/^(heute|morgen)$/.test(tagWort(tag, h))) gross.appendChild(el('p', '', tagLang(tag)));
    nimm.addEventListener('click', function () { nehmen(z); });
    gross.appendChild(nimm);
    var weitere = alle ? dreiVorschlaege(alle).slice(1) : [];
    if (!weitere.length) return;
    gross.appendChild(el('p', 'ph-t-auch', 'Auch möglich'));
    var platz = el('div', 'ph-z-nah');
    weitere.forEach(function (x) {
      var t = teileZeit(x.beginn), b = el('button', 'ph-t-zeit', wannText(x.beginn, h));
      b.setAttribute('aria-label', tagLang(t.tag) + ', ' + t.uhr + ' Uhr');
      b.addEventListener('click', function () { nehmen(x); });
      platz.appendChild(b);
    });
    gross.appendChild(platz);
  }
  /** Zeiten als Tasten, je Tag eine Überschrift. */
  function zeitTage(liste, zeiten, nehmen, h) {
    var tag = '', raster = null;
    zeiten.forEach(function (z) {
      var t = teileZeit(z.beginn);
      if (t.tag !== tag) {
        tag = t.tag;
        var wort = tagWort(tag, h);
        liste.appendChild(el('p', 'ph-t-tag', (/^(heute|morgen)$/.test(wort) ? wort.charAt(0).toUpperCase() + wort.slice(1) + ', ' : '') + tagLang(tag)));
        raster = el('div', 'ph-t-raster');
        liste.appendChild(raster);
      }
      var b = el('button', 'ph-t-zeit', t.uhr);
      b.setAttribute('aria-label', tagLang(t.tag) + ', ' + t.uhr + ' Uhr');
      b.addEventListener('click', function () { nehmen(z); });
      raster.appendChild(b);
    });
  }
  /** Öffentliche Regeln einer Terminart (Nummer aus dem Link); {} = nichts bekannt, zum Beispiel ein älterer Praxisserver. */
  function regelZu(frei, nr) { var r = frei && nr > 0 && frei.regeln ? frei.regeln[nr] : null; return r && typeof r === 'object' ? r : {}; }
  /** Weitere Terminart „für alle“ (ab 0.19.0) oder null. */
  function artZu(frei, nr) { return frei && Array.isArray(frei.arten) ? frei.arten.filter(function (a) { return a.nr === nr && Array.isArray(a.zeiten); })[0] || null : null; }
  /** Freie Zeiten dieser Terminart; null = öffentlich gibt es keine, dann geht es nur am Telefon. */
  function zeitenZu(frei, nr) {
    if (!frei || !(nr > 0)) return null;
    if (frei.nr === nr) return Array.isArray(frei.zeiten) ? frei.zeiten : null;
    var a = artZu(frei, nr);
    return a && a.zeiten;
  }
  /** „Montag, 4. Januar um 11:00 Uhr“, wenn die Praxis anruft „… ab 11:00 Uhr“ (so steht es auch in der SMS). */
  function satzZeit(sek, anruf) { var t = teileZeit(sek); return tagLang(t.tag) + (anruf ? ' ab ' : ' um ') + t.uhr + UHR; }
  /** Eintrag für den Handykalender. Er heißt nur „Termin“: ohne Praxis, Ort, Link und Vorbereitung, denn den Kalender sehen oft auch andere. */
  function kalenderDatei(beginn, uid, jetzt) {
    var utc = function (sek) { return new Date(sek * 1000).toISOString().replace(/[-:]|\.[0-9]+/g, ''); };
    return ['BEGIN:VCALENDAR', 'VERSION:2.0', 'PRODID:-//Praxis//Termin//DE', 'BEGIN:VEVENT', 'UID:' + uid, 'DTSTAMP:' + utc(jetzt), 'DTSTART:' + utc(beginn), 'DURATION:PT30M', 'SUMMARY:Termin',
      'END:VEVENT', 'END:VCALENDAR', ''].join('\r\n');
  }
  /** Taste „In den Handykalender“ mit Hinweis darunter. Die Datei entsteht im Browser, beim Webserver kommt nichts an. */
  function kalenderTaste(beginn) {
    var h = el('div', 'ph-t-handykalender'), b = el('button', 'ph-t-zweit', 'In den Handykalender'), uid = kennung();
    b.addEventListener('click', function () {
      var a = el('a'), u = URL.createObjectURL(new Blob([kalenderDatei(beginn, uid, Date.now() / 1000)], {type: 'text/calendar;charset=utf-8'}));
      a.href = u;
      a.download = 'termin.ics';
      a.hidden = true;
      h.appendChild(a);
      a.click();
      h.removeChild(a);
      setTimeout(function () { URL.revokeObjectURL(u); }, 60000);
    });
    h.appendChild(b);
    h.appendChild(el('p', 'ph-t-klein', 'Ändert sich der Termin, bitte auch dort ändern.'));
    return h;
  }

  // Gemeinsam für Akuttermin, weitere Terminarten und die Seiten hinter einem Link
  function taste(klasse, text, tun) { var b = el('button', klasse, text); b.addEventListener('click', tun); return b; }
  function tasten(l) { var d = el('div', 'ph-t-tasten'); l.forEach(function (t) { if (t) d.appendChild(t); }); return d; }
  function meldung(text) { var p = el('p', 'ph-t-meldung', text); p.setAttribute('role', 'status'); return p; }
  function kasten(klasse, kopf, text, knoepfe) {
    var k = el('div', 'ph-t-kasten ' + klasse);
    k.appendChild(el('b', '', kopf));
    k.appendChild(el('p', '', text));
    k.appendChild(tasten(knoepfe));
    return k;
  }
  /** Notfall- oder Krisenkasten zu dem, was jemand getippt hat; null = nichts gefunden oder schon verneint. nochmal() nach „Nein“. */
  function wortKasten(suche, verneint, telefon, nochmal, weiter) {
    var offen = function (l) { return l.filter(function (w) { return !verneint[w]; }); };
    var not = offen(suche.notfall), krise = offen(suche.krise);
    if (!not.length && !krise.length) return null;
    var nein = taste('ph-t-zweit', not.length ? 'Nein, kein Notfall' : weiter || 'Weiter zum Termin', function () { not.concat(krise).forEach(function (w) { verneint[w] = true; }); nochmal(); });
    return not.length ? kasten('ph-t-rot', 'Ist das jetzt ein Notfall?', 'Dann rufen Sie bitte sofort 112 an. Warten Sie nicht auf einen Termin.', [anrufTaste('112', '112 anrufen', 'ph-t-112'), nein])
      : kasten('ph-t-ruhig', 'Sie sind nicht allein.', 'Bei Gefahr rufen Sie bitte 112 an. Reden können Sie jederzeit, kostenlos: Telefonseelsorge 0800 111 0 111.',
        [anrufTaste('112', '112 anrufen', 'ph-t-112'), anrufTaste('08001110111', '0800 111 0 111 anrufen', 'ph-t-haupt'), telefon ? anrufTaste(telefon, 'Praxis anrufen', 'ph-t-zweit') : null, nein]);
  }
  /** Zur Online-Anfrage wechseln, die passende Kachel ist dann schon angekreuzt. von und zu = Teile der Hülle. */
  /**
   * „Sonstiges“: Wer dort akute Beschwerden beschreibt, bekommt beim Tippen den Akuttermin vorgeschlagen, bei Notfall- und Krisenwörtern die 112. Nur, wenn die Seite einen Akuttermin hat; die Wörter
   * kommen mit den freien Zeiten. Was jemand schreibt, bleibt dabei im Browser. Liefert eine Funktion: Steht noch eine Notfallfrage offen? Dann geht nichts hinaus, bis sie beantwortet ist.
   */
  function sonstigesWachen(box) {
    var feld = box.querySelector('.ph-af-teil[data-art="sonstiges"] textarea'), huelle = box.closest('.ph-af-huelle');
    var akut = (huelle && huelle.querySelector('.ph-termin:not(.ph-arten)')) || document.querySelector('.ph-termin:not(.ph-arten)');
    if (!feld || !akut) return function () { return false; };
    var platz = el('div', 'ph-af-akut'), frei = null, laedt = null, verneint = {}, nein = false;
    platz.setAttribute('aria-live', 'polite');
    feld.insertAdjacentElement('afterend', platz);
    var offen = function () { return platz.querySelector('.ph-t-rot, .ph-t-ruhig') !== null; };
    var malen = function () {
      var vorher = offen();
      platz.textContent = '';
      if (!frei || feld.value.trim() === '') return;
      var s = wortsuche(feld.value, {notfall: frei.notfall, krise: frei.krise, anlaesse: frei.anlaesse});
      var telefon = frei.telefon || akut.getAttribute('data-telefon') || '';
      var k = wortKasten(s, verneint, telefon, function () { malen(); feld.focus(); }, 'Weiter zur Nachricht');
      if (k) { platz.appendChild(k); if (!vorher) platz.scrollIntoView({block: 'center'}); return; }
      if (nein || !s.vorschlaege.length) return;
      var z = frei.buchen && frei.zeiten.length ? frei.zeiten[0] : null;
      if (!z && !telefon) return;
      k = kasten('ph-t-akut', 'Haben Sie akute Beschwerden?', z ? 'Der nächste Akuttermin ist ' + wannText(z.beginn, teileZeit(frei.jetzt).tag) + '.' : 'Dann rufen Sie uns bitte an. Eine Nachricht lesen wir vielleicht erst später.',
        [z ? taste('ph-t-haupt', 'Akuttermin buchen', function () { if (akut.phAkut) akut.phAkut(); if (!akut.closest('dialog')) akut.scrollIntoView(); }) : anrufTaste(telefon, 'Praxis anrufen', 'ph-t-haupt'),
          taste('ph-t-zweit', 'Nein, nur Nachricht', function () { nein = true; malen(); feld.focus(); })]);
      platz.appendChild(k);
    };
    var laden = function () {
      if (laedt) return;
      laedt = freiLaden(box.getAttribute('data-route') || '').then(function (j) {
        if (!j || j.ok !== true || !Array.isArray(j.zeiten)) return;
        frei = {buchen: !!j.buchen, zeiten: j.zeiten, jetzt: j.jetzt, telefon: j.telefon || '', notfall: j.notfall || [], krise: j.krise || [], anlaesse: j.anlaesse || []};
        malen();
      }).catch(function () { laedt = null; });      // nächstes Zeichen: noch einmal
    };
    feld.addEventListener('focus', function () { laedt = null; laden(); });
    feld.addEventListener('input', function () { if (feld.value.trim() === '') { verneint = {}; nein = false; } laden(); malen(); });
    return function () { if (feld.closest('fieldset').disabled) return false; malen(); if (!offen()) return false; platz.scrollIntoView({block: 'center'}); return true; };
  }
  function anfrageZeigen(huelle, von, zu, art) {
    var fenster = huelle.closest('dialog');
    von.hidden = true;
    zu.hidden = false;
    var i = art && art.indexOf(' ') < 0 ? zu.querySelector('input[name="art"][value="' + art + '"]') : null;
    if (i && !i.checked) { i.checked = true; i.dispatchEvent(new Event('change', {bubbles: true})); }
    if (fenster) fenster.scrollTop = 0; else huelle.scrollIntoView();
    i = i || zu.querySelector('input[name="art"]');
    if (i) i.focus({preventScroll: true});
  }
  /**
   * Zurück-Taste (Handy, Browser): einen Schritt zurück statt weg von der Seite mit allen Eingaben. Dafür liegt ein zweiter Eintrag derselben Adresse im Verlauf,
   * ohne jede Angabe; er verschwindet, sobald er nicht mehr gebraucht wird. darf() = jetzt nicht, solange gesendet wird.
   */
  function verlaufWache(darf, zurueck) {
    var an = false, still = null, rollen = 'auto';
    var wieder = function () { setTimeout(function () { if (!an) history.scrollRestoration = rollen; }, 100); };
    var w = {
      ist: function () { return an; },
      an: function () {
        if (an || !window.history || !history.pushState) return;
        try { rollen = history.scrollRestoration || 'auto'; history.scrollRestoration = 'manual'; history.pushState({phTermin: 1}, ''); an = true; } catch (e) { an = false; }
      },
      aus: function (danach) {
        if (!an) { if (danach) danach(); return; }
        an = false;
        if (history.state && history.state.phTermin) { still = danach || function () {}; history.back(); } else if (danach) danach();
        wieder();
      },
      vergessen: function () { an = false; }
    };
    window.addEventListener('popstate', function () {
      if (still) { var f = still; still = null; f(); return; }
      if (!an) return;
      an = false;
      if (darf()) zurueck(); else w.an();
      wieder();
    });
    return w;
  }
  /** Felder unter „Für wen?“: Beschriftung je Person, lesen und prüfen. heute() = Datum, handy() = Text am Feld für die Handynummer. */
  function personFelder(box, form, heute, handy) {
    var eins = function (s) { return box.querySelector(s); };
    var fuer = function () { var i = form.querySelector('input[name="fuer"]:checked'); return i ? i.value : 'selbst'; };
    /** Bei Kindern und anderen Personen steht an jedem Feld, wessen Angabe gemeint ist; der Browser schlägt dann nicht den eigenen Namen vor. */
    var wessen = function () {
      var w = fuer() === 'kind' ? ' des Kindes' : fuer() === 'andere' ? ' der Person' : '';
      [['vorname', 'Vorname', 'given-name'], ['nachname', 'Nachname', 'family-name']].forEach(function (x) {
        var i = form.elements[x[0]];
        eins('label[for="' + i.id + '"]').textContent = x[1] + w;
        i.autocomplete = w ? 'off' : x[2];
      });
      eins('.ph-t-gebtext').textContent = 'Geburtsdatum' + w;
      eins('.ph-t-geb').parentNode.setAttribute('aria-label', 'Geburtsdatum' + w);
      eins('label[for="' + form.elements.handy.id + '"]').textContent = (w ? 'Ihre Handynummer' : 'Handynummer') + handy();
      [['tag', 'bday-day'], ['monat', 'bday-month'], ['jahr', 'bday-year']].forEach(function (x) { form.elements[x[0]].autocomplete = w ? 'off' : x[1]; });
    };
    var fehler = function (name, text) {
      var p = eins('.ph-t-fehler[data-zu="' + name + '"]');
      if (!p.id) p.id = form.elements.text.id + '-' + name;
      p.textContent = text;
      p.hidden = text === '';
      (name === 'geburtsdatum' ? ['tag', 'monat', 'jahr'] : [name]).forEach(function (n) { form.elements[n].setAttribute('aria-invalid', text !== '' ? 'true' : 'false'); form.elements[n].setAttribute('aria-describedby', p.id); });
      return text === '' ? 0 : 1;
    };
    // Tag und Monat voll: gleich ins nächste Feld
    [['tag', 'monat'], ['monat', 'jahr']].forEach(function (x) { form.elements[x[0]].addEventListener('input', function () { if (/^[0-9]{2}$/.test(this.value)) form.elements[x[1]].focus(); }); });
    form.addEventListener('change', function (e) { if (e.target.name === 'fuer') wessen(); if (e.target.name === 'einwilligung' && e.target.checked) fehler('einwilligung', ''); });
    return {
      wessen: wessen,
      /** Freiwillige Frage nach der Erinnerung: nur, wenn die Praxis so viele Tage vorher erinnert und der Termin spät genug ist. */
      fragen: function (tage, tag) { eins('.ph-t-erinnern').hidden = !(tage > 0 && tag > tagPlus(heute(), tage)); },
      lesen: function () {
        var w = function (n) { return form.elements[n].value.trim(); };
        var f = eins('.ph-t-erinnern'), e = f.hidden ? null : f.querySelector('input:checked');
        return Object.assign({vorname: w('vorname'), nachname: w('nachname'), geburtsdatum: geburtstag(w('tag'), w('monat'), w('jahr'), heute()), handy: handyNummer(w('handy')), fuer: fuer(), einwilligung: form.elements.einwilligung.checked}, e ? {erinnern: e.value === 'ja'} : {});
      },
      pruefen: function (d) {
        var n = fehler('vorname', d.vorname ? '' : 'Bitte den Vornamen eintragen.') + fehler('nachname', d.nachname ? '' : 'Bitte den Nachnamen eintragen.')
          + fehler('geburtsdatum', d.geburtsdatum ? '' : 'Bitte Tag, Monat und Jahr eintragen, zum Beispiel 01 04 1970.')
          + fehler('handy', d.handy ? '' : 'Bitte eine Handynummer eintragen (beginnt mit 015, 016 oder 017).')
          + fehler('einwilligung', d.einwilligung ? '' : 'Bitte ankreuzen, sonst dürfen wir Ihre Angaben nicht annehmen.');
        if (n) eins('[aria-invalid="true"]').focus();
        return n === 0;
      },
      leeren: function () {
        wessen();
        box.querySelectorAll('.ph-t-fehler').forEach(function (f) { f.hidden = true; });
        box.querySelectorAll('[aria-invalid]').forEach(function (i) { i.removeAttribute('aria-invalid'); });
      }
    };
  }
  /** Gebucht: Tag, Uhrzeit, Hinweise und SMS. hinweise = [[Klasse, Text], …], Leeres bleibt weg. */
  function gebucht(k, wann, anruf, hinweise) {
    var t = teileZeit(wann);
    k.textContent = '';
    k.appendChild(el('p', '', anruf ? 'Wir rufen Sie an:' : 'Ihr Termin:'));
    k.appendChild(el('strong', '', anruf ? satzZeit(wann, true) : tagLang(t.tag) + ', ' + t.uhr + UHR));
    hinweise.forEach(function (x) { if (x[1]) k.appendChild(el('p', x[0], x[1])); });
    k.appendChild(el('p', '', 'Sie bekommen eine SMS. Damit können Sie auch absagen.'));
    k.appendChild(kalenderTaste(wann));
  }
  /** Keine Antwort bekommen. Noch einmal gefragt wird mit derselben Kennung: Ist die Buchung schon da, sagt die Homepage nur noch einmal ja. */
  function ungewiss(k, telefon, nochmal) {
    var n = taste('ph-t-haupt', 'Noch einmal versuchen', function () { if (nochmal() === false) return; n.disabled = true; n.textContent = 'Bitte warten …'; });
    k.textContent = '';
    k.appendChild(el('strong', '', 'Wir wissen nicht, ob es geklappt hat.'));
    k.appendChild(el('p', '', 'Bitte versuchen Sie es noch einmal. Doppelt gebucht wird dabei nichts.'));
    k.appendChild(n);
    k.appendChild(el('p', '', 'Kommt keine SMS, rufen Sie uns bitte an.'));
    if (telefon) k.appendChild(anrufTaste(telefon, telefon, 'ph-t-zweit'));
  }
  /**
   * Frage vor der Buchung (ab 0.19.0): zwei gleich große Tasten. Die richtige Antwort führt gleich weiter, die andere zeigt, was stattdessen hilft. Die Antwort
   * bleibt im Browser. was = {weiter, telefon, anfrage}; anfrage null = es gibt keine Online-Anfrage für Sonstiges.
   */
  function frageStellen(ziel, frage, was) {
    var antwort = function (a) {
      if (a === frage.richtig) { was.weiter(); return; }
      var k = el('div', 'ph-t-kasten ph-t-ruhig ph-q-nein'), p = el('p', '', frage.hinweis || 'Bitte rufen Sie uns an, dann finden wir den richtigen Termin.');
      p.tabIndex = -1;
      k.appendChild(p);
      k.appendChild(tasten([was.telefon ? anrufTaste(was.telefon, 'Anrufen', 'ph-t-haupt') : null, was.anfrage ? taste('ph-t-zweit', 'Anfrage schicken', was.anfrage) : null]));
      k.appendChild(taste('ph-t-aendern', 'Antwort ändern', function () { frageStellen(ziel, frage, was); ziel.querySelector('button').focus(); }));
      ziel.textContent = '';
      ziel.appendChild(el('p', 'ph-q-frage', frage.text));
      ziel.appendChild(k);
      p.focus();
    };
    var wahl = el('div', 'ph-q-tasten');
    wahl.setAttribute('role', 'group');
    wahl.setAttribute('aria-label', frage.text);
    wahl.appendChild(taste('ph-q-taste', 'Ja', function () { antwort('ja'); }));
    wahl.appendChild(taste('ph-q-taste', 'Nein', function () { antwort('nein'); }));
    ziel.textContent = '';
    ziel.appendChild(el('p', 'ph-q-frage', frage.text));
    ziel.appendChild(wahl);
  }

  function terminEinrichten(box) {
    var form = box.querySelector('.ph-t-form'), huelle = box.closest('.ph-af-huelle'), fenster = box.closest('dialog');
    var eigen = huelle ? box.parentNode : null;                                                                    // Hälfte mit dem Akuttermin
    var andere = huelle ? Array.prototype.filter.call(huelle.children, function (c) { return c !== eigen; })[0] : null;   // Hälfte mit den Kacheln
    var kachel = andere ? andere.querySelector('.ph-t-kachel') : null;
    var zuerst = !huelle || huelle.classList.contains('ph-t-zuerst');
    if (!krypto || !krypto.subtle || typeof Intl === 'undefined' || !form) return;   // dann bleibt „Bitte rufen Sie uns an“ stehen
    var route = box.getAttribute('data-route') || '', telefon = box.getAttribute('data-telefon') || '';
    var eins = function (s) { return box.querySelector(s); };
    var alle = function (s) { return Array.prototype.slice.call(box.querySelectorAll(s)); };
    var vorrat = ticketVorrat(route);
    var frei = null, geladen = 0, stand = '', seite = 'anruf', platz = null, lauf = 0, sendet = false, uhr = null;
    var verneint = {}, auTag = '', au = {von: '', bis: ''}, auPlatz = eins('.ph-t-au'), zStand = '';
    var beantwortet = '';                                // Frage der Praxis, die schon richtig beantwortet ist
    var abgelehnt = false;                               // „Bitte rufen Sie uns an“ kam erst beim Buchen: Die Eingaben stehen noch da
    var jetzt = function () { return frei ? frei.jetzt + (Date.now() - geladen) / 1000 : Date.now() / 1000; };
    var heute = function () { return teileZeit(jetzt()).tag; };
    var angehakt = function (name) { return alle('input[name="' + name + '"]').filter(function (i) { return i.checked; }).map(function (i) { return i.value; }); };
    /** Gewählte Felder kennzeichnen (Klasse statt :has(), das ältere Handys nicht kennen). */
    var malen = function () { alle('.ph-t-wahl').forEach(function (l) { l.classList.toggle('ph-t-an', l.querySelector('input').checked); }); };
    var titel = {1: 'Worum geht es?', 2: 'Zeit wählen', 3: 'Für wen?'};

    var zeigen = function (neu, ruhig) {
      seite = neu;
      if (neu !== 'anruf') abgelehnt = false;
      if (neu === 2 || neu === 3 || neu === 'au') wache.an(); else if (!abgelehnt) wache.aus();
      if (neu === 1) vorfrage();
      alle('[data-seite]').forEach(function (s) { s.hidden = s.getAttribute('data-seite') !== String(neu); });
      form.hidden = ['1', '2', '3', 'au'].indexOf(String(neu)) < 0;
      var nr = neu === 'au' ? 2 : neu, schritt = eins('.ph-t-schritt');
      schritt.hidden = !titel[nr];
      schritt.textContent = titel[nr] ? 'Schritt ' + nr + ' von 3 · ' + titel[nr] : '';
      eins('.ph-t-titel').setAttribute('aria-label', 'Akuttermin' + (titel[nr] ? ', ' + schritt.textContent : neu === 'anruf' ? ', bitte rufen Sie uns an' : ''));   // wird nach jedem Schritt vorgelesen
      eins('.ph-t-notfall').hidden = neu === 'fertig';
      eins('.ph-t-zurueck').hidden = !(neu === 2 || neu === 3 || neu === 'au' || abgelehnt || ((neu === 1 || neu === 'anruf') && !zuerst));
      if (neu === 1 || neu === 'au') eins(neu === 1 ? '.ph-t-bedarf' : '.ph-t-auplatz').insertAdjacentElement(neu === 1 ? 'afterend' : 'beforeend', auPlatz);
      alle('.ph-t-fehlt').forEach(function (f) { f.textContent = ''; });
      if (ruhig) return;
      if (fenster) fenster.scrollTop = 0; else if (box.getBoundingClientRect().top < 0) box.scrollIntoView();
      eins(neu === 'fertig' ? '.ph-t-fertig' : '.ph-t-titel').focus({preventScroll: true});
    };

    /** Ein Schritt zurück; Eingaben bleiben stehen. Für die Taste oben links, die Zurück-Taste des Handys und Esc. */
    var zurueck = function () {
      if (sendet) return;
      if (abgelehnt) { zeigen(3); return; }
      if (seite === 2) { zeigen(1); return; }
      platz = null;
      zeitenZeichnen();
      zeigen(2);
    };
    var wache = verlaufWache(function () { return !sendet; }, zurueck);      // Zurück-Taste ab Schritt 2

    /** Frage der Praxis, bevor es losgeht (ab 0.19.0); der Rest von Schritt 1 kommt erst danach. */
    var vorfrage = function () {
      var s = eins('[data-seite="1"]'), da = s.querySelector('.ph-q'), frage = frei && frei.frage, stand = frage ? JSON.stringify(frage) : '';
      if (stand === beantwortet || !stand) { if (da) { s.removeChild(da); s.classList.remove('ph-q-offen'); } return; }
      if (da && da.getAttribute('data-frage') === stand) return;
      if (!da) { da = s.insertBefore(el('div', 'ph-q'), s.firstChild); s.classList.add('ph-q-offen'); }
      da.setAttribute('data-frage', stand);
      frageStellen(da, frage, {telefon: telefon, anfrage: andere && andere.querySelector('input[name="art"][value="sonstiges"]') ? function () { zurAnfrage('sonstiges'); } : null,
        weiter: function () { beantwortet = stand; vorfrage(); eins('.ph-t-titel').focus({preventScroll: true}); }});
    };

    // ---- Worum geht es? ----
    var anlaesseZeichnen = function () {
      var k = eins('.ph-t-anlaesse'), an = angehakt('anlass');
      k.textContent = '';
      frei.anlaesse.forEach(function (a) {
        var l = wahlFeld('checkbox', 'anlass', String(a.id));
        l.firstChild.checked = an.indexOf(String(a.id)) >= 0;
        l.appendChild(symbol(a.symbol));
        l.appendChild(el('span', '', a.name));
        l.appendChild(el('i'));
        k.appendChild(l);
      });
      malen();
    };
    /** Offener Notfall- oder Krisenkasten: erst beantworten, dann weiter. */
    var gefragt = function () { return eins('.ph-t-vorschlag .ph-t-kasten') !== null; };
    var tippen = function () {
      var ziel = eins('.ph-t-vorschlag'), s = wortsuche(form.elements.text.value, frei);
      var vorher = gefragt(), k = wortKasten(s, verneint, telefon, function () { tippen(); form.elements.text.focus(); });
      ziel.textContent = '';
      if (k) {
        ziel.appendChild(k);
        if (!vorher) ziel.scrollIntoView({block: 'center'});     // über der Bildschirmtastatur sichtbar
        return;
      }
      var gewaehlte = angehakt('anlass');
      var v = s.vorschlaege.filter(function (x) { return x.art === 'anlass' ? gewaehlte.indexOf(String(x.id)) < 0 : andere && andere.querySelector('input[name="art"][value="' + x.art + '"]'); });
      if (!v.length) return;
      ziel.appendChild(el('p', 'ph-t-klein', 'Meinen Sie das?'));
      v.forEach(function (x) {
        var b = el('button', 'ph-t-vor');
        b.appendChild(el('b', '', x.name));
        if (x.art !== 'anlass') b.appendChild(el('small', '', 'Dafür brauchen Sie keinen Termin.'));
        b.addEventListener('click', function () {
          if (x.art !== 'anlass') { zurAnfrage(x.art); return; }
          var i = eins('input[name="anlass"][value="' + x.id + '"]');
          i.checked = true;
          malen();
          tippen();
          i.focus();
        });
        ziel.appendChild(b);
      });
    };
    var zurAnfrage = function (art) { anfrageZeigen(huelle, eigen, andere, art); };

    // ---- Krankschreibung ----
    var auBox = null;                                    // {tasten: {Tag: Knopf}, wahl: Zeile „Di 12.01. – Do 14.01.“, zahl: „3 Tage“}
    var auZeigen = function () {
      if (!auBox) return;
      var letzter = tagPlus(au.von || auTag, AU_TAGE - 1), n = 0;
      Object.keys(auBox.tasten).forEach(function (d) {
        var b = auBox.tasten[d], an = au.von !== '' && d >= au.von && d <= au.bis;
        if (an) n++;
        b.disabled = d > letzter;
        b.classList.toggle('ph-t-an', an);
        b.setAttribute('aria-pressed', an ? 'true' : 'false');
      });
      auBox.wahl.textContent = !n ? '' : au.von === au.bis ? tagKurz(au.von) : tagKurz(au.von) + ' – ' + tagKurz(au.bis);
      auBox.zahl.textContent = !n ? '' : n === 1 ? '1 Tag' : n + ' Tage';
    };
    /** Kalender für die Krankschreibung: von drei Tagen vor dem Termin an, höchstens 14 Tage, alle Wochen auf einmal. */
    var auZeichnen = function (tag) {
      if (tag === auTag && auPlatz.firstChild) return;
      if (au.von && (au.von > tag || au.von < tagPlus(tag, -AU_VOR))) au = {von: '', bis: ''};     // Gewähltes bleibt, soweit es noch passt
      auTag = tag;
      auPlatz.textContent = '';
      auPlatz.appendChild(el('p', 'ph-t-frage', 'Von wann bis wann?'));
      auPlatz.appendChild(el('p', 'ph-t-klein', 'Ersten und letzten Tag antippen. Nur ein Tag? Einmal antippen.'));
      var erster = tagPlus(tag, -AU_VOR), letzter = tagPlus(tag, AU_TAGE - 1), m1 = MONATE[Number(erster.slice(5, 7)) - 1], m2 = MONATE[Number(letzter.slice(5, 7)) - 1];
      var kasten = el('div', 'ph-z-kalender ph-t-aukal'), gitter = el('div', 'ph-z-gitter'), ergebnis = el('p', 'ph-t-bis');
      auBox = {tasten: {}, wahl: el('b'), zahl: el('span')};
      kasten.setAttribute('role', 'group');
      kasten.setAttribute('aria-label', 'Krankschreibung: von wann bis wann?');
      kasten.appendChild(el('p', 'ph-t-aumonat', m1 === m2 ? m1 : m1 + ' – ' + m2));
      [1, 2, 3, 4, 5, 6, 0].forEach(function (n) { var s = el('span', 'ph-z-wt', WOCHENTAGE[n].slice(0, 2)); s.setAttribute('aria-hidden', 'true'); gitter.appendChild(s); });
      for (var i = (wochentag(erster) + 6) % 7; i > 0; i--) gitter.appendChild(el('span'));
      for (var d = erster; d <= letzter; d = tagPlus(d, 1)) (function (x) {
        var b = el('button', 'ph-z-frei');
        b.type = 'button';
        b.setAttribute('aria-label', tagLang(x));
        b.appendChild(el('span', '', String(Number(x.slice(8)))));
        if (x === heute()) b.appendChild(el('small', '', 'heute'));
        b.addEventListener('click', function () { au = auWahl(au, x, auTag); auZeigen(); alle('.ph-t-fehlt').forEach(function (f) { f.textContent = ''; }); });
        auBox.tasten[x] = b;
        gitter.appendChild(b);
      })(d);
      kasten.appendChild(gitter);
      auPlatz.appendChild(kasten);
      ergebnis.setAttribute('role', 'status');
      ergebnis.appendChild(auBox.wahl);
      ergebnis.appendChild(auBox.zahl);
      auPlatz.appendChild(ergebnis);
      auPlatz.appendChild(el('p', 'ph-t-klein', 'Frühestens 3 Tage vor dem Termin, höchstens 14 Tage.'));
      auPlatz.appendChild(el('p', 'ph-t-klein', 'Ihr Wunsch. Ob und wie lange, entscheidet die Ärztin oder der Arzt.'));
      auZeigen();
    };
    var auGewuenscht = function () { return angehakt('bedarf').indexOf('au') >= 0; };
    var fehlt = function (nr, text) { var f = eins('[data-seite="' + nr + '"] .ph-t-fehlt'); f.textContent = text; return false; };
    var bedarfGezeigt = false;
    var schritt1 = function () {
      if (gefragt()) { eins('.ph-t-vorschlag').scrollIntoView({block: 'center'}); return fehlt(1, 'Bitte beantworten Sie erst die Frage im Kasten.'); }
      if (!angehakt('anlass').length && !form.elements.text.value.trim()) return fehlt(1, 'Bitte tippen Sie an, worum es geht, oder schreiben Sie es kurz.');
      // Der Teil liegt am Handy unter der Taste „Weiter“: einmal darauf hinweisen, beim zweiten Mal geht es ohne weiter
      if (!angehakt('bedarf').length && !bedarfGezeigt) { bedarfGezeigt = true; eins('.ph-t-bedarf').scrollIntoView({block: 'center'}); return fehlt(1, 'Nur wenn Sie es brauchen: Rezept oder Krankschreibung antippen. Sonst noch einmal auf „Weiter“.'); }
      if (auGewuenscht() && !au.von) { auPlatz.scrollIntoView({block: 'center'}); return fehlt(1, 'Bitte tippen Sie im Kalender an, von wann bis wann.'); }
      eins('.ph-t-meldung').textContent = '';
      if (platz && gibtEs(platz)) weiterNachZeit(); else { zeitenZeichnen(); zeigen(2); }
      laden();
      return true;
    };

    // ---- Zeit wählen ----
    var gibtEs = function (z) { return frei.zeiten.some(function (x) { return x.platz === z.platz; }); };
    var zeitenZeichnen = function () {
      zStand = JSON.stringify(frei.zeiten);
      zeitWahl(eins('[data-seite="2"]'), frei.zeiten, nehmen, jetzt());
    };
    var nehmen = function (z) { platz = z; weiterNachZeit(); };
    var weiterNachZeit = function () {
      var tag = teileZeit(platz.beginn).tag;
      if (auGewuenscht() && tag !== auTag) { auZeichnen(tag); auPlatz.hidden = false; zeigen('au'); return; }
      eins('.ph-t-gewaehlt b').textContent = tagLang(tag) + ', ' + teileZeit(platz.beginn).uhr + UHR;
      person.fragen(frei.erinnern, tag);
      zeigen(3);
    };
    var zeitWeg = function () {
      platz = null;
      zeitenZeichnen();
      zeigen(2);
      eins('.ph-t-meldung').textContent = 'Diese Zeit ist gerade weg. Die nächste freie ist ' + wannText(frei.zeiten[0].beginn, heute()) + '.';
    };

    // ---- Für wen? ----
    var person = personFelder(box, form, heute, function () { return ' für die SMS'; });
    var angaben = function () {
      var bedarf = angehakt('bedarf');
      return Object.assign({art: 'buchung', buchung: kennung(), platz: platz.platz}, person.lesen(), {anlaesse: angehakt('anlass').map(Number), text: form.elements.text.value.trim().slice(0, 120),
        beratung: false, rezept: bedarf.indexOf('rezept') >= 0, au: auGewuenscht() ? {ab: au.von, tage: tageZahl(au.von, au.bis)} : null});
    };
    var absenden = async function (d, wann, unsicher) {
      var dieser = lauf, e = 'zu';
      sendet = true;
      try { e = await terminSenden(route, vorrat, frei.schluessel, d, d.platz, form.elements.webseite.value); } catch (x) { e = 'zu'; }
      sendet = false;
      if (dieser !== lauf) return;      // Fenster inzwischen geschlossen
      if (e === 'weg') { freiMerk = null; await laden(); if (dieser !== lauf) return; if (frei) frei.zeiten = frei.zeiten.filter(function (z) { return z.platz !== d.platz; }); if (frei && frei.zeiten.length) zeitWeg(); else zeigen('anruf'); vorrat.holen().catch(function () {}); return; }
      if (e === 'ok') { fertig(wann); return; }
      if (e === 'unklar' || unsicher) { unklar(d, wann); return; }
      abgelehnt = true;
      zeigen('anruf');
    };
    var buchen = async function () {
      if (sendet) return;
      var d = angaben(), knopf = eins('.ph-t-buchen');
      if (!person.pruefen(d)) return;
      if (!gibtEs(platz) && frei.zeiten.length) { zeitWeg(); return; }
      knopf.disabled = true;
      knopf.textContent = 'Wird gebucht …';
      await absenden(d, platz.beginn, false);
      knopf.disabled = false;
      knopf.textContent = 'Termin buchen';
    };
    /** Hinweis der Praxis zu dieser Terminart. */
    var nur = function () { return (frei && frei.hinweis) || 'Nur für akute Beschwerden, keine anderen Anliegen.'; };
    var fertig = function (wann) {
      var k = eins('.ph-t-fertig'), r = regelZu(frei, frei ? frei.nr : 0);
      vergessen();
      gebucht(k, wann, r.a, [['ph-t-vorb', r.vor], ['ph-t-nur', nur()]]);
      abschluss(k);
    };
    var unklar = function (d, wann) {
      var k = eins('.ph-t-fertig');
      ungewiss(k, telefon, function () { if (sendet) return false; clearTimeout(uhr); absenden(d, wann, true); });
      abschluss(k);
    };
    var abschluss = function (k) {
      var zu = el('button', 'ph-t-zweit', 'Fertig');
      zu.addEventListener('click', schliessen);
      k.appendChild(zu);
      zeigen('fertig');
      clearTimeout(uhr);
      uhr = setTimeout(schliessen, VERGESSEN_NACH);
    };
    var schliessen = function () { if (fenster && fenster.open) fenster.close(); else beginnen(); };

    // ---- Rahmen ----
    var vergessen = function () {
      clearTimeout(uhr);
      lauf++;
      form.reset();
      malen();
      person.leeren();
      verneint = {};
      beantwortet = '';
      platz = null;
      auTag = '';
      au = {von: '', bis: ''};
      auBox = null;
      auPlatz.textContent = eins('.ph-t-vorschlag').textContent = eins('.ph-t-meldung').textContent = '';
      auPlatz.hidden = true;
    };
    /** Kachel und erste Seite nach dem, was gerade frei ist. */
    var anzeigen = function () {
      var da = !!(frei && frei.buchen && frei.zeiten.length && frei.schluessel);
      if (kachel) {
        kachel.disabled = false;
        kachel.querySelector('small').textContent = da ? 'Termin ' + wannText(frei.zeiten[0].beginn, heute()) : 'Bitte rufen Sie uns an';
      }
      // Wer schon seine Angaben eintippt, wird nicht unterbrochen; beim Buchen zeigt sich, ob es noch geht.
      if (!da) { if (!sendet && ['fertig', 3, 'au'].indexOf(seite) < 0) zeigen('anruf', true); return; }
      alle('.ph-t-nur').forEach(function (p) { p.textContent = nur(); });
      var neu = JSON.stringify(frei.anlaesse);
      if (neu !== stand) { stand = neu; anlaesseZeichnen(); }
      if (seite === 'laden' || (seite === 'anruf' && !abgelehnt)) zeigen(1, true); else if (seite === 1) vorfrage();
      if (seite === 1 && !au.von) auZeichnen(teileZeit(frei.zeiten[0].beginn).tag);
      if (seite === 2 && JSON.stringify(frei.zeiten) !== zStand) zeitenZeichnen();
    };
    var laden = async function () {
      try { var j = await freiLaden(route); if (!j || j.ok !== true || !Array.isArray(j.zeiten)) throw new Error('Antwort'); frei = j; geladen = Date.now(); } catch (e) { if (Date.now() - geladen > BEHALTEN) frei = null; }   // kurzes Funkloch: weiter mit dem letzten Stand
      anzeigen();
    };
    /** Akuttermin öffnen. */
    var beginnen = function () {
      vergessen();
      freiMerk = null;
      zeigen('laden', true);
      laden();
      vorrat.holen().catch(function () {});
    };
    var sichtbar = function () { return box.getClientRects().length > 0; };

    form.querySelector('.ph-af-sperre').disabled = false;
    alle('.ph-t-weg[data-weg]').forEach(function (b) { b.hidden = !andere; b.addEventListener('click', function () { zurAnfrage(b.getAttribute('data-weg')); }); });
    eins('.ph-t-weiter').addEventListener('click', schritt1);
    eins('.ph-t-auweiter').addEventListener('click', function () { if (!au.von) fehlt('au', 'Bitte tippen Sie im Kalender an, von wann bis wann.'); else weiterNachZeit(); });
    eins('.ph-t-aendern').addEventListener('click', function () { platz = null; zeitenZeichnen(); zeigen(2); });
    eins('.ph-t-zurueck').addEventListener('click', function () {
      if (seite === 1 || (seite === 'anruf' && !abgelehnt)) { eigen.hidden = true; andere.hidden = false; kachel.focus(); return; }
      zurueck();
    });
    eins('.ph-t-nochmal').hidden = false;
    eins('.ph-t-nochmal').addEventListener('click', async function () {
      var b = this, vorher = abgelehnt;
      b.disabled = true;
      b.textContent = 'Bitte warten …';
      freiMerk = null;
      vorrat.holen().catch(function () {});
      await laden();
      b.disabled = false;
      b.textContent = 'Noch einmal versuchen';
      if (seite === 'anruf' && vorher && frei && frei.buchen && frei.zeiten.length) { if (platz && gibtEs(platz)) zeigen(3); else zeitWeg(); } else if (seite === 'anruf') b.focus(); else eins('.ph-t-titel').focus({preventScroll: true});
    });
    form.elements.text.addEventListener('input', function () { fehlt(1, ''); tippen(); });
    form.addEventListener('change', function (e) {
      malen();
      if (e.target.name === 'anlass') { fehlt(1, ''); if (!gefragt()) tippen(); }
      if (e.target.value === 'au' && e.target.name === 'bedarf') { auPlatz.hidden = !e.target.checked; if (e.target.checked) { auZeichnen(platz ? teileZeit(platz.beginn).tag : auTag || teileZeit(frei.zeiten[0].beginn).tag); auPlatz.scrollIntoView({block: 'nearest'}); } }
      if (e.target.name === 'bedarf') fehlt(1, '');
    });
    form.addEventListener('submit', function (e) { e.preventDefault(); if (seite === 1) schritt1(); else if (seite === 3) buchen(); });
    window.addEventListener('pagehide', function () { wache.vergessen(); vergessen(); if (seite !== 'anruf') zeigen(frei ? 1 : 'anruf', true); });
    setInterval(function () { if (sichtbar() && !document.hidden && !sendet && [1, 2, 3, 'au', 'anruf'].indexOf(seite) >= 0) laden(); }, TERMIN_NEU);
    var hierher = function () {
      if (kachel && eigen.hidden) { andere.hidden = true; eigen.hidden = false; beginnen(); }
      eins('.ph-t-titel').focus({preventScroll: true});
      if (fenster) fenster.scrollTop = 0;
    };
    if (kachel) kachel.addEventListener('click', hierher);
    box.phAkut = hierher;             // für die Direktlinks, siehe direktlink()
    if (andere) box.phAnfrage = zurAnfrage;
    if (fenster) {
      fenster.addEventListener('cancel', function (e) { if (!wache.ist() || !sichtbar()) return; e.preventDefault(); zurueck(); });    // Esc und Zurück-Taste neuerer Handys
      fenster.addEventListener('close', function () { wache.aus(); vergessen(); if (huelle) { eigen.hidden = !zuerst; andere.hidden = zuerst; } });
      box.phOeffnen = function () { if (kachel && !zuerst) { freiMerk = null; laden(); } else beginnen(); };
    } else if (zuerst) beginnen(); else laden();
  }

  /** Seite /?pt mit einem Link ohne Tag und Uhrzeit (SMS vor 0.18.0): nur absagen. Der Code aus der SMS steht hinter „#“. Ohne gültigen Code läuft alles genauso ab, damit die Seite nichts verrät. */
  function absageEinrichten(seite) {
    var knopf = seite.querySelector('.ph-ab-ja'), status = seite.querySelector('.ph-ab-status'), route = seite.getAttribute('data-route') || '';
    if (!knopf || !krypto || !krypto.subtle) return;
    var code = linkLesen(location.hash, Date.now() / 1000).code || b64(zufall(17)).replace(/\+/g, '-').replace(/\//g, '_').slice(0, 22);
    var vorrat = ticketVorrat(route), daten = {art: 'absage', buchung: kennung(), code: code};
    vorrat.holen().catch(function () {});
    // Zweiter Link im selben Tab: Der Browser lädt dann nicht neu, abgesagt würde der Termin aus der ersten SMS
    window.addEventListener('hashchange', function () { location.reload(); });
    knopf.disabled = false;
    knopf.addEventListener('click', async function () {
      knopf.disabled = true;
      knopf.textContent = 'Wird abgesagt …';
      status.textContent = '';
      var e = 'zu';
      try { var frei = await holen(route + '/termin/frei'); e = await terminSenden(route, vorrat, frei.schluessel, daten, '', ''); } catch (x) { e = 'zu'; }
      if (e === 'ok') {
        seite.querySelector('.ph-ab-frage').hidden = true;
        status.textContent = 'Danke. Falls der Termin noch bestand, ist er abgesagt.';
        if (window.history && history.replaceState) history.replaceState(null, '', location.pathname + location.search);
      } else {
        knopf.disabled = false;
        knopf.textContent = 'Ja, absagen';
        status.textContent = 'Gerade nicht möglich, bitte rufen Sie uns an.';
      }
      status.focus();
    });
  }

  // ---- Seite hinter dem Link aus der SMS (ab 0.18.0): www.example.org/?pt#<Code><Zeit><Nummer>[n] ----------------------------
  // Tag und Uhrzeit stehen im Link hinter „#“, der Browser schickt das nie an den Webserver. Gezeigt wird nur, was im Link steht und was ohnehin öffentlich
  // ist. So sieht die Seite für gültige, erfundene, abgesagte und verlegte Termine immer gleich aus; geprüft wird erst auf dem Praxisserver.
  var Z64 = 'ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789-_';
  var LINK_AB = 1735689600;      // 01.01.2025, 0 Uhr UTC; ab da zählen drei Zeichen in Schritten von fünf Minuten
  var LINK_SCHRITT = 300;
  var LINK_RUND = 262144;        // 64 × 64 × 64 Schritte sind rund 910 Tage, danach geht es von vorn los
  /**
   * Link lesen: 22 Zeichen Code (SMS vor 0.18.0), dahinter 3 Zeichen Zeit und 1 Zeichen Nummer der Terminart, dahinter „n“, wenn die Praxis abgesagt hat und der
   * Patient eine neue Zeit wählen soll. beginn 0 = keine Zeit im Link, code '' = kein brauchbarer Link. Von den möglichen Zeiten gilt die, die jetzt am nächsten liegt.
   * Manche SMS-Apps nehmen ein Zeichen dahinter mit in den Link oder schneiden ihn ab. Der Code zählt dann trotzdem: Sonst sähe die Absage gelungen aus und käme nie an.
   */
  function linkLesen(hash, jetzt) {
    var text = String(hash || ''), m = text.match(/^#([A-Za-z0-9_-]{22})([A-Za-z0-9_-]{3})([A-Za-z0-9_-])(n?)(?![A-Za-z0-9_-])/);
    if (!m) return {code: (text.match(/^#([A-Za-z0-9_-]{22})/) || ['', ''])[1], beginn: 0, nr: 0, neu: false};
    var w = m[2].split('').reduce(function (s, c) { return s * 64 + Z64.indexOf(c); }, 0);
    var runde = Math.round(((jetzt - LINK_AB) / LINK_SCHRITT - w) / LINK_RUND);
    return {code: m[1], beginn: LINK_AB + (w + runde * LINK_RUND) * LINK_SCHRITT, nr: Z64.indexOf(m[3]), neu: m[4] === 'n'};
  }
  var LINK_ALLE = 8;             // höchstens so viele Termine in einem Code, gleich in Aenderlink::ALLE_MAX (Kalender)
  /**
   * Ab 0.26.0: ein Code für alle Termine eines Zettels, /?pt#<Code><Zeit><Nummer>.<Code><Zeit><Nummer>… Leer, wenn es nur einer ist: Dann gilt linkLesen() wie immer.
   * Ein abgeschnittener letzter Teil fällt weg. Nach der Uhrzeit sortiert, jeder Code einmal.
   */
  function linkListe(hash, jetzt) {
    var m = String(hash || '').match(/^#[A-Za-z0-9_-]{26}(?:\.[A-Za-z0-9_-]{26}(?![A-Za-z0-9_-]))+/), da = {};
    if (!m) return [];
    return m[0].slice(1).split('.').slice(0, LINK_ALLE).map(function (t) { var l = linkLesen('#' + t, jetzt); l.teil = t; return l; })
      .filter(function (l) { return l.beginn && !da[l.code] && (da[l.code] = true); }).sort(function (a, b) { return a.beginn - b.beginn; });
  }
  /** Verschieben: Die Praxis erlaubt es (v), es gibt öffentliche Zeiten dieser Terminart, und bis zum Termin bleiben mehr als „bis“ Minuten. */
  function darfVerschieben(frei, nr, beginn, jetzt) {
    var r = regelZu(frei, nr);
    return r.v === true && zeitenZu(frei, nr) !== null && jetzt <= beginn - (r.bis || 0) * 60;
  }
  /** Weniger als „warn“ Minuten vorher: erst nachfragen. 0 = nie. */
  function mussWarnen(frei, nr, beginn, jetzt) { var w = regelZu(frei, nr).warn || 0; return w > 0 && beginn - jetzt < w * 60; }
  /** Nach einer Absage der Praxis: neue Zeit noch „neu“ Tage nach dem entfallenen Termin, unabhängig von „v“ und den Fristen. */
  function darfNeuWaehlen(frei, beginn, jetzt) { return !!frei && jetzt <= beginn + (frei.neu || 0) * 86400; }

  /** Unter jedem Termin; stimmt für die SMS und für den Zettel. */
  var SO_WAR_ES = 'So war der Termin vereinbart. Haben wir danach etwas geändert oder abgesagt, gilt unsere letzte SMS.';

  function linkEinrichten(seite) {
    var liste = linkListe(location.hash, Date.now() / 1000), l = liste[0] || linkLesen(location.hash, Date.now() / 1000), ziel = seite.querySelector('.ph-l-ansicht');
    if (ziel && location.hash.length < 2) {
      // Neu geladen, nachdem alles erledigt war, oder die Adresse ohne den Teil hinter „#“: Hier gibt es nichts abzusagen
      seite.querySelector('.ph-ab-frage').hidden = true;
      ziel.appendChild(el('h1', '', 'Ihr Termin'));
      ziel.appendChild(el('p', 'ph-l-satz', 'Bitte öffnen Sie den Link aus unserer letzten SMS.'));
      ziel.hidden = false;
      window.addEventListener('hashchange', function () { location.reload(); });
      return;
    }
    if (!l.beginn || !ziel || !krypto || !krypto.subtle || typeof Intl === 'undefined') { if (!liste.length) absageEinrichten(seite); else seite.querySelector('.ph-ab-status').textContent = 'Gerade nicht möglich, bitte rufen Sie uns an.'; return; }      // bei mehreren nie raten, welcher gemeint ist
    var route = seite.getAttribute('data-route') || '', telefon = seite.getAttribute('data-telefon') || '', kontakt = seite.getAttribute('data-kontakt') || '';
    var vorrat = ticketVorrat(route), frei = null, geladen = 0, ansicht = '', auffrischen = null, sendet = false, vergeben = {}, filter = filterNeu();
    var absage = {art: 'absage', buchung: kennung(), code: l.code}, mehrere = liste.length > 1;
    var wache = false, still = null, zurueckZu = null, leise = false;
    var jetzt = function () { return frei ? frei.jetzt + (Date.now() - geladen) / 1000 : Date.now() / 1000; };
    var regel = function () { return regelZu(frei, l.nr); };
    var wann = function (sek) { return satzZeit(sek, regel().a); };

    // Zurück-Taste: eine Ansicht zurück statt weg von der Seite. Dafür liegt ein zweiter Eintrag derselben Adresse im Verlauf.
    var wacheAn = function () { if (wache || !window.history || !history.pushState) return; try { history.pushState({phLink: 1}, ''); wache = true; } catch (e) { wache = false; } };
    var wacheAus = function (danach) { if (wache) { wache = false; still = danach; history.back(); } else danach(); };
    window.addEventListener('popstate', function () {
      if (still) { var f = still; still = null; f(); return; }
      if (!wache) return;
      wache = false;
      if (sendet) wacheAn(); else if (zurueckZu) zurueckZu();
    });
    var ohneCode = function () { if (window.history && history.replaceState) history.replaceState(null, '', location.origin + location.pathname + location.search); };

    /** Ansicht zeigen. zurueck = Ansicht davor (null: erste). auffrischen = was zu tun ist, wenn neue Zeiten geladen sind. */
    var zeigen = function (name, titel, teile, zurueck, frisch) {
      var erste = ansicht === '', h = el('h1', '', titel), bleibt = leise && ansicht === name, hoehe = window.pageYOffset, dabei = ziel.contains(document.activeElement);
      ansicht = name;
      zurueckZu = zurueck || null;
      auffrischen = frisch || null;
      h.tabIndex = -1;
      ziel.textContent = '';
      [h].concat(teile).forEach(function (t) { if (t) ziel.appendChild(t); });
      seite.querySelector('.ph-l-fuss').hidden = !!ziel.querySelector('a[href^="tel:"]') || !telefon;     // die Nummer steht dann schon als Taste da
      if (zurueck) wacheAn(); else if (name === 'auswahl' || name === 'termin' || name === 'zeit') wacheAus(function () {});
      if (erste) return;
      window.scrollTo(0, bleibt ? hoehe : 0);          // von selbst nachgeladen: Wer gerade eine Zeit sucht, bleibt an seiner Stelle
      if (!bleibt || dabei) h.focus({preventScroll: true});
    };
    var anrufen = function (text) { return telefon ? anrufTaste(telefon, text, 'ph-t-zweit') : null; };
    var gross = function (vor, sek) { var p = el('p', 'ph-l-wann'); if (vor) p.appendChild(el('span', '', vor)); p.appendChild(el('b', '', wann(sek))); return p; };

    var laden = async function () {
      try { var j = await holen(route + '/termin/frei'); if (!j || j.ok !== true || !Array.isArray(j.zeiten)) throw new Error('Antwort'); frei = j; geladen = Date.now(); } catch (e) { if (Date.now() - geladen > BEHALTEN) frei = null; }
      if (auffrischen && !sendet) { leise = true; try { auffrischen(); } finally { leise = false; } }
    };
    /** Zeiten zur Wahl; ohne die bisherige und ohne solche, die gerade ein anderer genommen hat. */
    var zeiten = function () { return (zeitenZu(frei, l.nr) || []).filter(function (z) { return !vergeben[z.platz] && (l.neu || z.beginn !== l.beginn); }); };

    // ---- Ansicht 0: ein Code für alle Termine eines Zettels ----
    // Die Auswahl zeigt nur, was im Link steht. Ob ein Termin noch gilt, weiß die Seite auch hier nicht; je Handlung geht genau ein Code verschlüsselt hinaus.
    var kommende = function () { return liste.filter(function (x) { return x.beginn > jetzt(); }); };
    var andererTermin = function () { return mehrere && kommende().length > (kommende().indexOf(l) < 0 ? 0 : 1) ? taste('ph-t-zweit', 'Zurück zu allen Terminen', auswahl) : null; };
    var zurAuswahl = function () { return andererTermin() ? auswahl : null; };
    var oeffnen = function (x) {
      if (x !== l) { l = x; vergeben = {}; filter = filterNeu(); absage = {art: 'absage', buchung: kennung(), code: l.code}; }
      termin();
    };
    var auswahl = function () {
      var offen = kommende(), text = function (x) { return satzZeit(x.beginn, regelZu(frei, x.nr).a).replace(/ (um|ab) (?=\d)/, ' $1\u00a0'); };     // „um 08:10 Uhr“ bleibt zusammen
      if (!offen.length) { zeigen('auswahl', 'Diese Termine sind vorbei.', [], null, function () { if (kommende().length) auswahl(); }); return; }
      if (offen.length === 1) { oeffnen(offen[0]); return; }
      var stand = function () { return kommende().map(text).join(); }, vorher = stand();
      zeigen('auswahl', 'Welchen Termin?', [tasten(offen.map(function (x) { return taste('ph-t-zweit ph-l-einer', text(x), function () { oeffnen(x); }); })), el('p', 'ph-t-klein', 'So waren die Termine vereinbart. Haben wir danach etwas geändert oder abgesagt, gilt unsere letzte SMS.')], null,
        function () { if (stand() !== vorher) auswahl(); });
    };

    // ---- Ansicht 1: Ihr Termin ----
    var termin = function () {
      // Geht die Uhr des Handys falsch, stellt die Uhrzeit der Homepage es gleich danach richtig
      if (l.beginn <= jetzt()) { zeigen('termin', 'Dieser Termin ist vorbei.', [mehrere && kommende().length ? tasten([taste('ph-t-zweit', 'Zurück zu allen Terminen', auswahl)]) : null], zurAuswahl(), function () { if (l.beginn > jetzt()) termin(); else if (frei) auffrischen = null; }); return; }
      var andere = taste('ph-t-haupt', 'Bitte warten …', function () { fragen('zeit', andere); }), nicht = el('p', 'ph-l-satz', 'Andere Zeit? Bitte rufen Sie uns an.');
      var nein = taste('ph-t-zweit', 'Absagen', function () { fragen('absagen', nein); });
      var vor = el('p', 'ph-t-vorb'), wort = gross('', l.beginn);
      var fuellen = function (da) {
        if (l.beginn <= jetzt()) { termin(); return; }
        var geht = da && darfVerschieben(frei, l.nr, l.beginn, jetzt());
        andere.hidden = da && !geht;
        andere.disabled = !da;
        andere.textContent = da ? 'Andere Zeit wählen' : 'Bitte warten …';
        nicht.hidden = !da || geht;
        vor.textContent = regel().vor || '';
        vor.hidden = !regel().vor;
        wort.lastChild.textContent = wann(l.beginn);
        ziel.querySelector('h1').textContent = regel().a ? 'Wir rufen Sie an' : 'Ihr Termin';
      };
      zeigen('termin', 'Ihr Termin', [wort, vor, nicht, tasten([andere, nein, kalenderTaste(l.beginn), andererTermin()]),
        el('p', 'ph-t-klein', SO_WAR_ES)], zurAuswahl(), function () { fuellen(true); });
      fuellen(bereit);
    };
    var bereit = false;       // die erste Antwort ist da (auch eine gescheiterte)

    // ---- Ansicht 2: kurz vorher erst nachfragen ----
    var fragen = async function (was, knopf) {
      if (!bereit) { knopf.disabled = true; knopf.textContent = 'Bitte warten …'; var dieser = l; await geholt; if (ansicht !== 'termin' || l !== dieser) return; }
      if (mussWarnen(frei, l.nr, l.beginn, jetzt())) warnung(was); else weiter(was, termin);
    };
    var weiter = function (was, zurueck) { if (was === 'zeit') zeit('', zurueck); else absagen(zurueck); };
    var warnung = function (was) {
      var r = regel(), p = el('p', 'ph-l-satz', r.text || '');
      if (!r.text) {
        p.appendChild(document.createTextNode('Es kann etwas dazwischenkommen. Aber so kurz vorher können wir den Platz oft nicht mehr vergeben. Das führt zu '));
        p.appendChild(el('b', '', 'Ausfällen in der Praxis'));
        p.appendChild(document.createTextNode(r.a ? '. Passt es Ihnen doch? Danke!' : '. Können Sie doch kommen? Danke!'));
      }
      zeigen('warnung', r.a ? 'Passt es Ihnen doch?' : 'Können Sie doch kommen?', [p, tasten([taste('ph-t-haupt', 'Termin behalten', termin),
        taste('ph-t-zweit', was === 'zeit' ? 'Trotzdem verschieben' : 'Trotzdem absagen', function () { weiter(was, function () { warnung(was); }); }), anrufen('Ich bin krank – Praxis anrufen')]),
        frei && frei.vermerk ? el('p', 'ph-t-klein', 'Kurzfristige Änderungen vermerken wir in der Praxis.') : null], termin);
    };

    var entfallen = function () { return (regel().a ? 'Unser Anruf' : 'Ihr Termin') + ' ist entfallen'; };
    // ---- Ansicht 3: neue Zeit (auch nach einer Absage der Praxis, dann ist es die erste Ansicht) ----
    var zeit = function (text, zurueck) {
      var liste = zeiten(), noch = !l.neu || darfNeuWaehlen(frei, l.beginn, jetzt());
      var kopf = gross(l.neu ? 'Bisher:' : regel().a ? 'Unser Anruf bis jetzt:' : 'Ihr Termin bis jetzt:', l.beginn), wahl = el('div', 'ph-l-zeiten'), teile = [kopf];
      var stand = function () { return JSON.stringify([!!frei, !l.neu || darfNeuWaehlen(frei, l.beginn, jetzt()), zeiten()]); }, vorher = stand();
      if (liste.length && noch) {
        if (l.neu) teile.push(el('p', 'ph-l-satz', 'Bitte wählen Sie eine neue Zeit.'));
        (frei.nr === l.nr ? zeitWahl : zeitWahlFilter)(wahl, liste, function (z) { bestaetigen(z, function () { zeit('', zurueck); }); }, jetzt(), frei.nr === l.nr ? true : filter, true);      // Filter nie beim Akuttermin
        teile.push(meldung(text), wahl);
        if (l.neu) teile.push(el('p', 'ph-t-klein', 'Haben Sie schon eine neue Zeit gewählt? Dann gilt unsere letzte SMS.'));
        else teile.push(tasten([taste('ph-t-zweit', 'Termin behalten', termin)]));
      } else if (l.neu) {
        var b = taste('ph-t-zweit', 'Noch einmal versuchen', async function () { b.disabled = true; b.textContent = 'Bitte warten …'; await laden(); if (ansicht === 'zeit') zeit('', zurueck); });
        var k = el('a', 'ph-t-zweit', 'Nachricht an die Praxis');
        k.href = kontakt || '#';
        teile.push(el('p', 'ph-l-satz', !noch && frei ? 'Über diesen Link geht es nicht mehr. Bitte rufen Sie uns an.' : frei ? 'Online ist gerade nichts frei. Bitte rufen Sie uns an.' : 'Online gerade nicht möglich, bitte rufen Sie uns an.'),
          tasten([telefon ? anrufTaste(telefon, telefon, 'ph-t-haupt') : null, kontakt ? k : null, frei && !noch ? null : b]));
      } else {
        teile.push(meldung(text), el('p', 'ph-l-satz', 'Gerade ist keine andere Zeit frei. Ihr Termin bleibt bestehen.'),
          tasten([taste('ph-t-haupt', 'Termin behalten', termin), taste('ph-t-zweit', 'Absagen', function () { absagen(function () { zeit('', zurueck); }); }), anrufen('Praxis anrufen')]));
      }
      zeigen('zeit', l.neu ? entfallen() : 'Neue Zeit wählen', teile, zurueck, function () { if (stand() !== vorher) zeit('', zurueck); });
    };

    // ---- Ansicht 4: bestätigen ----
    var bestaetigen = function (z, zurueck) {
      // Für den Webserver ist es eine gewöhnliche Buchung; dass sie einen Termin ersetzt, steht nur im verschlüsselten Paket. Je gewählter Zeit eine Kennung:
      // Beim Wiederholen bucht dieselbe Kennung nie doppelt.
      var d = {art: 'verschieben', buchung: kennung(), platz: z.platz, code: l.code, von: l.beginn}, unsicher = false;
      var text = l.neu ? 'Diese Zeit nehmen' : 'Auf diese Zeit verschieben', status = meldung('');
      var ja = taste('ph-t-haupt', text, function () {
        if (!l.neu && !darfVerschieben(frei, l.nr, l.beginn, jetzt())) { termin(); return; }
        senden(ja);
      });
      var senden = async function (knopf) {
        if (sendet) return;
        var e = 'zu', vorher = knopf.textContent;
        sendet = true;
        knopf.disabled = true;
        knopf.textContent = 'Bitte warten …';
        status.textContent = '';
        try { e = await terminSenden(route, vorrat, frei.schluessel, d, d.platz, ''); } catch (x) { e = 'zu'; }
        sendet = false;
        if (e === 'ok') { ergebnis(); return; }
        vorrat.holen().catch(function () {});
        if (e === 'weg') { vergeben[d.platz] = 1; auffrischen = null; var dieser = l; await laden(); if (l !== dieser || ansicht !== 'bestaetigen') return; zeit(zeiten().length ? 'Diese Zeit ist gerade weg. Bitte wählen Sie eine andere.' : 'Diese Zeit ist gerade weg.', zurueckWeiter); return; }
        if (e === 'unklar' || unsicher) { unsicher = true; unklar(senden); return; }
        knopf.disabled = false;
        knopf.textContent = vorher;
        status.textContent = l.neu ? 'Das hat gerade nicht geklappt. Bitte versuchen Sie es noch einmal oder rufen Sie uns an.' : 'Das hat gerade nicht geklappt, Ihr Termin bleibt wie bisher. Bitte versuchen Sie es noch einmal oder rufen Sie uns an.';
      };
      zeigen('bestaetigen', l.neu ? 'Diese Zeit nehmen?' : 'Termin verschieben?', [gross('Neu:', z.beginn), l.neu ? null : gross('Bisher:', l.beginn), status, tasten([ja, taste('ph-t-zweit', 'Zurück', zurueck)])], zurueck);
    };
    var zurueckWeiter = l.neu ? null : termin;       // von der Zeitenliste zurück
    var unklar = function (senden) {
      var n = taste('ph-t-haupt', 'Noch einmal versuchen', function () { senden(n); });
      zeigen('unklar', 'Wir wissen nicht, ob es geklappt hat.', [el('p', 'ph-l-satz', 'Bitte versuchen Sie es noch einmal. Doppelt gebucht wird dabei nichts.'), tasten([n]), el('p', 'ph-l-satz', 'Kommt keine SMS, rufen Sie uns bitte an.')]);
    };

    // ---- Ansicht 5: Ergebnis, immer gleich ----
    var schluss = function (titel, satz) {
      liste = liste.filter(function (x) { return x !== l; });       // erledigt: steht nicht mehr zur Wahl, auch nicht nach dem Neuladen
      if (kommende().length) {
        zeigen('fertig', titel, [satz ? el('p', 'ph-l-satz', satz) : null, tasten([taste('ph-t-haupt', 'Fertig', function () { location.assign(location.origin + location.pathname); }), taste('ph-t-zweit', 'Zu den übrigen Terminen', auswahl)])]);
        wacheAus(function () {
          if (window.history && history.replaceState) history.replaceState(null, '', location.origin + location.pathname + location.search + '#' + liste.map(function (x) { return x.teil; }).join('.'));
          if (ansicht === 'fertig') { zurueckZu = auswahl; wacheAn(); }
        });
        return;
      }
      wacheAus(ohneCode);
      zeigen('fertig', titel, [satz ? el('p', 'ph-l-satz', satz) : null, tasten([taste('ph-t-zweit', 'Fertig', function () { location.assign(location.origin + location.pathname); })])]);
    };
    var ergebnis = function () { schluss('Wir haben Ihren Wunsch bekommen.', 'Die neue Zeit gilt, sobald unsere SMS da ist.' + (l.neu ? '' : ' Bis dahin gilt Ihr Termin wie bisher.')); };

    // ---- Absagen ----
    var absagen = function (zurueck) {
      var status = meldung(''), ja = taste('ph-t-haupt', 'Ja, absagen', async function () {
        if (sendet) return;
        var e = 'zu';
        sendet = true;
        ja.disabled = true;
        ja.textContent = 'Wird abgesagt …';
        status.textContent = '';
        try { if (!frei) await laden(); e = await terminSenden(route, vorrat, frei.schluessel, absage, '', ''); } catch (x) { e = 'zu'; }
        sendet = false;
        if (e === 'ok') { schluss('Danke. Falls der Termin noch bestand, ist er abgesagt.', ''); return; }
        vorrat.holen().catch(function () {});
        ja.disabled = false;
        ja.textContent = 'Ja, absagen';
        status.textContent = 'Gerade nicht möglich, bitte rufen Sie uns an.';
      });
      zeigen('absagen', 'Möchten Sie den ' + (regel().a ? 'Anruf' : 'Termin') + ' am ' + wann(l.beginn) + ' absagen?', [status, tasten([ja, taste('ph-t-zweit', 'Nein, behalten', termin)])], zurueck);
    };

    seite.querySelector('.ph-ab-frage').hidden = true;
    seite.querySelector('.ph-ab-status').hidden = true;
    ziel.hidden = false;
    // Zweiter Link im selben Tab: Der Browser lädt dann nicht neu, gelten muss aber der neue
    window.addEventListener('hashchange', function () { location.reload(); });
    vorrat.holen().catch(function () {});
    if (mehrere) auswahl(); else if (l.neu) zeigen('zeit', 'Ihr Termin ist entfallen', [gross('Bisher:', l.beginn), el('p', 'ph-l-satz', 'Freie Zeiten werden geladen …')]); else termin();
    var geholt = laden().then(function () { bereit = true; if (l.neu) zeit('', null); else if (auffrischen) auffrischen(); });
    setInterval(function () { if (auffrischen && !document.hidden && !sendet) laden(); }, TERMIN_NEU);
  }

  // ---- Weitere Terminarten und Terminlink (ab 0.19.0) --------------------------------------------------------------------------
  // Zeitwahl mit Filtern für „Termin buchen“, Terminlink und Verschieben: Gerechnet wird nur mit der geladenen Liste, der Webserver erfährt davon nichts.
  var FILTER_AB = 7;             // bis sechs Zeiten sieht man alle auf einen Blick
  var MITTAG = '12:00';

  /** halb '' | 'vor' | 'nach'; tage = Wochentage (0 = Sonntag); datum hebt die Wochentage auf; zeigen = so viele Tage in der Liste; monat = Blatt im Kalender. */
  function filterNeu() { return {halb: '', tage: [], datum: '', zeigen: 3, offen: false, monat: ''}; }
  function halbTag(z) { return teileZeit(z.beginn).uhr < MITTAG ? 'vor' : 'nach'; }
  function amTag(z, f) { var tag = teileZeit(z.beginn).tag; return f.datum ? tag === f.datum : !f.tage.length || f.tage.indexOf(wochentag(tag)) >= 0; }
  function zeitenGefiltert(zeiten, f) { return zeiten.filter(function (z) { return (!f.halb || halbTag(z) === f.halb) && amTag(z, f); }); }
  /** Passt nichts: die drei Zeiten, die dem Wunsch am nächsten liegen (am gewünschten Tag bzw. Wochentag, sonst die Tage daneben), nach Uhrzeit sortiert. */
  function amNaechsten(zeiten, f) {
    var abstand = function (z) {
      if (!f.datum) return amTag(z, f) ? 0 : 1;
      var t = f.datum.split('-');
      return Math.abs(z.beginn - Date.UTC(Number(t[0]), Number(t[1]) - 1, Number(t[2]), 11) / 1000);
    };
    return zeiten.slice().sort(function (a, b) { return abstand(a) - abstand(b) || a.beginn - b.beginn; }).slice(0, 3).sort(function (a, b) { return a.beginn - b.beginn; });
  }
  /** Tage mit freien Zeiten in der gewünschten Tageshälfte: {Datum: Anzahl}. */
  function filterTage(zeiten, f) {
    var o = {};
    zeiten.forEach(function (z) { if (!f.halb || halbTag(z) === f.halb) { var t = teileZeit(z.beginn).tag; o[t] = (o[t] || 0) + 1; } });
    return o;
  }
  function monatPlus(monat, n) { var t = monat.split('-'), m = Number(t[0]) * 12 + Number(t[1]) - 1 + n; return Math.floor(m / 12) + '-' + ('0' + (m % 12 + 1)).slice(-2); }

  /** Wie zeitWahl, dazu Tageszeit, Wochentage und Datum. f = filterNeu(), bleibt beim Nachladen erhalten. */
  function zeitWahlFilter(ziel, zeiten, nehmen, jetzt, f, mehr) {
    var h = teileZeit(jetzt).tag, war = ziel.contains(document.activeElement) ? document.activeElement.getAttribute('data-f') : null;
    ziel.textContent = '';
    if (zeiten.length < FILTER_AB) { zeitWahl(ziel, zeiten, nehmen, jetzt, mehr); return; }
    var gross = el('div', 'ph-t-naechster'), filter = el('div', 'ph-z-filter'), stand = el('p', 'ph-z-stand'), liste = el('div', 'ph-t-zeiten');
    [gross, filter, stand, liste].forEach(function (x) { ziel.appendChild(x); });
    stand.setAttribute('role', 'status');
    var knoepfe = [], malen = function () { knoepfe.forEach(function (k) { var an = k.an(); k.b.setAttribute('aria-pressed', an ? 'true' : 'false'); k.b.classList.toggle('ph-t-an', an); }); };
    var neu = function () { f.zeigen = 3; malen(); kalender(); ergebnis(); };
    var blase = function (reihe, name, text, lang, an, tun) {
      var b = taste('ph-z-blase', text, function () { tun(); neu(); });
      b.setAttribute('data-f', name);
      if (lang) b.setAttribute('aria-label', lang);
      knoepfe.push({b: b, an: an});
      reihe.appendChild(b);
      return b;
    };
    var reihe = function (text) { var r = el('div', 'ph-z-reihe'); r.setAttribute('role', 'group'); r.setAttribute('aria-label', text); filter.appendChild(r); return r; };
    filter.appendChild(el('p', 'ph-t-frage', 'Wann passt es Ihnen?'));

    // Tageszeit nur, wenn es beide Hälften gibt
    if (zeiten.some(function (z) { return halbTag(z) === 'vor'; }) && zeiten.some(function (z) { return halbTag(z) === 'nach'; })) {
      var r1 = reihe('Tageszeit');
      [['', 'Egal'], ['vor', 'Vormittags'], ['nach', 'Nachmittags']].forEach(function (x) { blase(r1, 'halb' + x[0], x[1], '', function () { return f.halb === x[0]; }, function () { f.halb = x[0]; }); });
    } else {
      f.halb = '';
    }
    var tage = [1, 2, 3, 4, 5, 6, 0].filter(function (n) { return zeiten.some(function (z) { return wochentag(teileZeit(z.beginn).tag) === n; }); }), r2 = reihe('Tag');
    f.tage = f.tage.filter(function (n) { return tage.indexOf(n) >= 0; });
    if (tage.length > 1) tage.forEach(function (n) {
      blase(r2, 'tag' + n, WOCHENTAGE[n].slice(0, 2), WOCHENTAGE[n], function () { return !f.datum && f.tage.indexOf(n) >= 0; }, function () {
        f.datum = '';
        f.tage = f.tage.indexOf(n) >= 0 ? f.tage.filter(function (x) { return x !== n; }) : f.tage.concat(n);
      });
    });
    var datum = taste('ph-z-blase ph-z-datum', '', function () { f.offen = !f.offen; f.monat = ''; kalender(); });
    datum.setAttribute('data-f', 'datum');
    r2.appendChild(datum);
    var weg = taste('ph-z-blase ph-z-weg', '', function () { f.datum = ''; f.offen = false; neu(); datum.focus(); });
    r2.appendChild(weg);
    var blatt = el('div', 'ph-z-kalender');
    blatt.id = 'ph-z-' + kennung().slice(0, 8);
    datum.setAttribute('aria-controls', blatt.id);
    filter.appendChild(blatt);

    // Kleiner Monatskalender: Nur Tage mit freien Zeiten sind Tasten, blättern geht nur, soweit es Zeiten gibt
    var kalender = function (richtung) {
      var frei = filterTage(zeiten, f), da = Object.keys(frei).sort(), erster = da[0].slice(0, 7), letzter = da[da.length - 1].slice(0, 7);
      datum.textContent = f.datum ? tagKurz(f.datum) : 'Datum wählen';
      datum.classList.toggle('ph-t-an', !!f.datum);
      datum.setAttribute('aria-expanded', f.offen ? 'true' : 'false');
      weg.hidden = !f.datum;
      weg.textContent = 'Datum aufheben';
      blatt.hidden = !f.offen;
      blatt.textContent = '';
      if (!f.offen) return;
      f.monat = f.monat || (f.datum ? f.datum.slice(0, 7) : erster);
      if (f.monat < erster) f.monat = erster;
      if (f.monat > letzter) f.monat = letzter;
      var kopf = el('div', 'ph-z-monat'), jahr = f.monat.split('-');
      var pfeil = function (n, text) {
        var b = taste('ph-z-pfeil', n < 0 ? '\u2039' : '\u203a', function () { f.monat = monatPlus(f.monat, n); kalender(n); });
        b.setAttribute('aria-label', text);
        b.disabled = n < 0 ? f.monat <= erster : f.monat >= letzter;
        return b;
      };
      var titel = el('b', '', MONATE[Number(jahr[1]) - 1] + ' ' + jahr[0]), gitter = el('div', 'ph-z-gitter'), n1 = f.monat + '-01';
      titel.setAttribute('aria-live', 'polite');
      [pfeil(-1, 'Monat davor'), titel, pfeil(1, 'Monat danach')].forEach(function (x) { kopf.appendChild(x); });
      [1, 2, 3, 4, 5, 6, 0].forEach(function (n) { var s = el('span', 'ph-z-wt', WOCHENTAGE[n].slice(0, 2)); s.setAttribute('aria-hidden', 'true'); gitter.appendChild(s); });
      for (var i = (wochentag(n1) + 6) % 7; i > 0; i--) gitter.appendChild(el('span'));
      for (var d = n1; d.slice(0, 7) === f.monat; d = tagPlus(d, 1)) (function (tag) {
        var nr = String(Number(tag.slice(8)));
        if (!frei[tag]) { var s = el('span', 'ph-z-zu', nr); s.setAttribute('aria-hidden', 'true'); gitter.appendChild(s); return; }
        var b = taste('ph-z-frei' + (tag === f.datum ? ' ph-t-an' : ''), nr, function () { f.datum = f.datum === tag ? '' : tag; f.tage = []; f.offen = false; neu(); datum.focus(); });
        b.setAttribute('aria-label', tagLang(tag) + ', ' + frei[tag] + (frei[tag] === 1 ? ' Zeit frei' : ' Zeiten frei'));
        b.setAttribute('aria-pressed', tag === f.datum ? 'true' : 'false');
        gitter.appendChild(b);
      })(d);
      blatt.appendChild(kopf);
      blatt.appendChild(gitter);
      if (richtung) { var p = kopf.querySelectorAll('button')[richtung < 0 ? 0 : 1]; if (p.disabled) p = kopf.querySelectorAll('button')[richtung < 0 ? 1 : 0]; p.focus(); }
    };

    var ergebnis = function () {
      var passend = zeitenGefiltert(zeiten, f), an = f.halb || f.tage.length || f.datum;
      zeitGross(gross, passend[0], nehmen, h, mehr ? passend : null);
      liste.textContent = '';
      if (!passend.length) {
        stand.textContent = 'Dazu ist gerade nichts frei. Am nächsten dran:';
        var naechste = el('div', 'ph-z-nah');
        amNaechsten(zeiten, f).forEach(function (z) { naechste.appendChild(taste('ph-t-zeit', wannText(z.beginn, h), function () { nehmen(z); })); });
        liste.appendChild(naechste);
        return;
      }
      stand.textContent = passend.length === 1 ? (an ? '1 Zeit passt' : '1 Zeit ist frei') : passend.length + (an ? ' Zeiten passen' : ' Zeiten sind frei');
      var rest = zeitRest(passend, mehr), reihenfolge = [];
      rest.forEach(function (z) { var t = teileZeit(z.beginn).tag; if (reihenfolge.indexOf(t) < 0) reihenfolge.push(t); });
      var bis = reihenfolge[f.zeigen - 1];
      zeitTage(liste, rest.filter(function (z) { return !bis || teileZeit(z.beginn).tag <= bis; }), nehmen, h);
      if (reihenfolge.length > f.zeigen) liste.appendChild(taste('ph-t-zweit ph-z-mehr', 'Mehr Tage zeigen', function () {
        var vorher = liste.querySelectorAll('.ph-t-raster').length;
        f.zeigen += 3;
        ergebnis();
        liste.querySelectorAll('.ph-t-raster')[vorher].querySelector('button').focus();      // weiter beim ersten neuen Tag
      }));
    };
    var datumDa = f.datum && zeiten.some(function (z) { return teileZeit(z.beginn).tag === f.datum; });
    if (f.datum && !datumDa) f.datum = '';
    malen();
    kalender();
    ergebnis();
    if (war) { var wieder = ziel.querySelector('[data-f="' + war + '"]'); if (wieder) wieder.focus(); }
  }

  // ---- Für wen ist eine Terminart? (ab 0.22.0) Dieselbe Rechnung wie Besuch::hindernis im Modul Kalender. war = „in diesem Quartal schon bei uns“ (null = nicht gefragt).
  var QUARTAL = ['Waren Sie in diesem Quartal (seit 1. Januar) schon bei uns?', 'Waren Sie in diesem Quartal (seit 1. April) schon bei uns?', 'Waren Sie in diesem Quartal (seit 1. Juli) schon bei uns?', 'Waren Sie in diesem Quartal (seit 1. Oktober) schon bei uns?'];
  /** Erster Tag des Quartals; plus = 1: des nächsten. */
  function quartalAb(iso, plus) {
    var j = Number(iso.slice(0, 4)), q = Math.floor((Number(iso.slice(5, 7)) - 1) / 3) + (plus || 0);
    if (q > 3) { q = 0; j++; }
    return j + '-' + ('0' + (q * 3 + 1)).slice(-2) + '-01';
  }
  /** Erster Tag für einen Zweitbesuch, '' = sofort. */
  function besuchAb(a, vers, heute) {
    if (!a.zweit_ab || (a.zweit_wen && a.zweit_wen !== vers)) return '';
    var q = quartalAb(heute, 1), t = a.zweit_ab < 0 ? q : tagPlus(heute, a.zweit_ab);
    return t < q ? t : q;
  }
  /** Passt dieser Tag? '' = ja, sonst versicherung | besuch | abstand. */
  function besuchHindernis(a, tag, war, vers, heute) {
    if (a.versicherung && vers && a.versicherung !== vers) return 'versicherung';
    if (war === null) return '';
    var zweit = war && quartalAb(tag) === quartalAb(heute), ab = zweit ? besuchAb(a, vers, heute) : '';
    if (a.besuch && (a.besuch === 'zweit') !== zweit) return 'besuch';
    return ab !== '' && tag < ab ? 'abstand' : '';
  }
  /** Welche Fragen braucht es vor der Auswahl? */
  function besuchFragen(arten) {
    var o = [];
    if (arten.some(function (a) { return a.versicherung || (a.zweit_ab && a.zweit_wen); })) o.push('versicherung');
    if (arten.some(function (a) { return a.besuch || a.zweit_ab; })) o.push('besuch');
    return o;
  }

  /** „Termin buchen“: Was für ein Termin? – Zeit wählen – Für wen? Bei nur einer Terminart entfällt die Liste. Macht eine Terminart nach Versicherung oder Besuch im Quartal einen Unterschied, steht davor eine kurze Frage. */
  function artEinrichten(box) {
    var form = box.querySelector('.ph-a-form'), huelle = box.closest('.ph-af-huelle'), fenster = box.closest('dialog');
    if (!krypto || !krypto.subtle || typeof Intl === 'undefined' || !form) return;   // dann bleibt „Bitte rufen Sie uns an“ stehen
    var eigen = huelle ? box.parentNode : null, kacheln = huelle ? huelle.firstElementChild : null, von = kacheln;       // von = Teil, aus dem man kam
    var kachel = kacheln ? kacheln.querySelector('.ph-a-kachel') : null, sonstiges = kacheln ? kacheln.querySelector('input[name="art"][value="sonstiges"]') : null;
    var route = box.getAttribute('data-route') || '', telefon = box.getAttribute('data-telefon') || '';
    var eins = function (s) { return box.querySelector(s); };
    var alle = function (s) { return Array.prototype.slice.call(box.querySelectorAll(s)); };
    var vorrat = ticketVorrat(route), frei = null, geladen = 0, seite = 'anruf', nr = 0, platz = null, filter = filterNeu(), lauf = 0, sendet = false, uhr = null;
    var verneint = {}, abgelehnt = false, zStand = '', lStand = '', nurNeu = false, antworten = {};      // nurNeu = über „Ich bin neu in der Praxis“ gekommen; antworten = {besuch: ja|nein, versicherung}
    var neuKachel = kacheln ? kacheln.querySelector('.ph-n-kachel') : null, akutBox = huelle ? huelle.querySelector('.ph-termin:not(.ph-arten)') : null;
    var jetzt = function () { return frei ? frei.jetzt + (Date.now() - geladen) / 1000 : Date.now() / 1000; };
    var heute = function () { return teileZeit(jetzt()).tag; };
    var roh = function () { return frei && Array.isArray(frei.arten) ? frei.arten.filter(function (a) { return Array.isArray(a.zeiten) && (!nurNeu || a.neu); }) : []; };
    var fragen = function () { var f = besuchFragen(roh().filter(function (a) { return a.zeiten.length; })); return nurNeu ? f.filter(function (x) { return x !== 'besuch'; }) : f; };
    var war = function () { return antworten.besuch ? antworten.besuch === 'ja' : null; };
    /** Was zu den Antworten passt, die für neue Patienten zuletzt. Eine Terminart ohne passende Zeit bleibt stehen, solange später eine kommen kann. */
    var arten = function () {
      var h = heute(), v = antworten.versicherung || '';
      return roh().filter(function (a) { return !(a.neu && war() && !nurNeu) && !(a.versicherung && v && a.versicherung !== v) && !(a.besuch === 'zweit' && war() === false); }).map(function (a) {
        return Object.assign({}, a, {zeiten: a.zeiten.filter(function (z) { return besuchHindernis(a, teileZeit(z.beginn).tag, war(), v, h) === ''; }), ab: war() ? (a.besuch === 'erst' ? quartalAb(h, 1) : besuchAb(a, v, h)) : ''});
      }).sort(function (a, b) { return (a.neu ? 1 : 0) - (b.neu ? 1 : 0); });
    };
    var art = function () { return arten().filter(function (a) { return a.nr === nr; })[0] || {name: '', zeiten: [], anruf: false, hinweis: '', frage: null}; };
    var malen = function () { alle('.ph-t-wahl').forEach(function (l) { l.classList.toggle('ph-t-an', l.querySelector('input').checked); }); };
    /** Gibt es vor der Zeitwahl etwas zu tun? Sonst zählt sie als erster von zwei Schritten. */
    var mitEins = function () { return arten().length > 1 || !!art().frage || fragen().length > 0; };
    /** Seite davor; null = zurück zu den Kacheln oder nirgendwohin. */
    var davor = function () {
      if (abgelehnt) return 3;
      if (seite === 3) return 2;
      if ((seite === 2 || seite === 'frage') && arten().length > 1) return 1;
      return [1, 2, 'frage', 'anruf'].indexOf(seite) >= 0 && Object.keys(antworten).length ? 'vorab' : null;
    };
    var person = personFelder(box, form, heute, function () { return art().anruf ? ', unter der wir Sie anrufen' : ' für die SMS'; });

    var zeigen = function (neu, ruhig) {
      seite = neu;
      if (neu !== 'anruf') abgelehnt = false;
      if (davor() !== null) wache.an(); else wache.aus();
      alle('[data-seite]').forEach(function (s) { s.hidden = s.getAttribute('data-seite') !== String(neu); });
      form.hidden = ['vorab', 1, 'frage', 2, 3].indexOf(neu) < 0;
      var stufe = {vorab: 1, 1: 1, frage: 1, 2: 2, 3: 3}[neu], schritt = eins('.ph-t-schritt'), wort = neu === 'vorab' ? 'Kurz vorab' : {1: 'Was für ein Termin?', 2: 'Zeit wählen', 3: 'Für wen?'}[stufe];
      schritt.hidden = !stufe;
      schritt.textContent = !stufe ? '' : neu === 'vorab' ? wort : 'Schritt ' + (mitEins() ? stufe + ' von 3' : stufe - 1 + ' von 2') + ' · ' + wort;
      var titel = eins('.ph-t-titel');
      titel.textContent = [2, 3, 'frage'].indexOf(neu) >= 0 && art().name ? art().name : 'Termin buchen';
      titel.setAttribute('aria-label', titel.textContent + (stufe ? ', ' + schritt.textContent : neu === 'anruf' ? ', bitte rufen Sie uns an' : ''));
      eins('.ph-t-notfall').hidden = neu === 'fertig';
      eins('.ph-t-zurueck').hidden = neu === 'laden' || neu === 'fertig' || (davor() === null && !kacheln);
      eins('.ph-t-fehlt').textContent = '';
      if (ruhig) return;
      if (fenster) fenster.scrollTop = 0; else if (box.getBoundingClientRect().top < 0) box.scrollIntoView();
      eins(neu === 'fertig' ? '.ph-t-fertig' : '.ph-t-titel').focus({preventScroll: true});
    };
    var zurueck = function () {
      if (sendet) return;
      var z = davor();
      if (z === null) { if (kacheln) { eigen.hidden = true; von.hidden = false; (von === kacheln ? (nurNeu ? neuKachel : kachel) : von.querySelector('.ph-t-titel')).focus(); } return; }
      if (z === 3) { zeigen(3); return; }
      platz = null;
      if (z === 'vorab') { vorab(); return; }
      if (z === 2) zeitenZeichnen(); else listeZeichnen();
      zeigen(z);
    };
    var wache = verlaufWache(function () { return !sendet; }, zurueck);

    // ---- Kurz vorab: Versicherung und Besuch im Quartal, nur wenn eine Terminart danach unterscheidet ----
    var akutHinweis = function () {
      if (akutBox && akutBox.phAkut) return taste('ph-t-aendern ph-a-akut', 'Bei akuten Beschwerden: Ich bin akut krank', function () { eigen.hidden = true; kacheln.hidden = false; akutBox.phAkut(); });
      return telefon ? el('p', 'ph-t-klein', 'Bei akuten Beschwerden rufen Sie uns bitte an.') : null;
    };
    var vorab = function (ruhig) {
      var ziel = eins('[data-seite="vorab"]'), liste = fragen(), h = heute();
      ziel.textContent = '';
      liste.forEach(function (f) {
        var text = f === 'versicherung' ? 'Wie sind Sie versichert?' : QUARTAL[Math.floor((Number(h.slice(5, 7)) - 1) / 3)];
        var reihe = el('div', 'ph-q-tasten' + (f === 'versicherung' ? ' ph-q-lang' : ''));
        reihe.setAttribute('role', 'group');
        reihe.setAttribute('aria-label', text);
        (f === 'versicherung' ? [['gesetzlich', 'gesetzlich'], ['privat', 'privat oder Selbstzahler']] : [['ja', 'Ja'], ['nein', 'Nein']]).forEach(function (x) {
          var b = taste('ph-q-taste', x[1], function () {
            antworten[f] = x[0];
            Array.prototype.forEach.call(reihe.children, function (y) { y.setAttribute('aria-pressed', y === b ? 'true' : 'false'); });
            if (liste.every(function (y) { return antworten[y]; })) { nr = 0; auswahl(); }
          });
          b.setAttribute('aria-pressed', antworten[f] === x[0] ? 'true' : 'false');
          reihe.appendChild(b);
        });
        ziel.appendChild(el('p', 'ph-q-frage', text));
        ziel.appendChild(reihe);
      });
      var a = liste.indexOf('besuch') >= 0 ? akutHinweis() : null;
      if (a) ziel.appendChild(a);
      zeigen('vorab', ruhig);
    };

    // ---- Was für ein Termin? ----
    var listeZeichnen = function () {
      var l = eins('.ph-a-liste');
      lStand = JSON.stringify(arten().map(function (a) { return [a.nr, a.name, a.zeiten[0]]; }));
      l.textContent = '';
      arten().forEach(function (a) {
        var z = a.zeiten[0], t = z ? teileZeit(z.beginn) : null, b = taste('ph-a-art', '', function () { waehlen(a.nr); });
        b.appendChild(el('b', '', a.name));
        if (a.neu) b.appendChild(el('small', 'ph-a-neu', 'für neue Patienten'));
        var wort = t ? tagWort(t.tag, heute()) : '';
        b.appendChild(el('small', '', t ? 'nächster freier: ' + (/^(heute|morgen)$/.test(wort) ? wort + ', ' + t.uhr + UHR : tagKurz(t.tag)) : a.ab ? 'wieder ab ' + tagKurz(a.ab) : 'zurzeit nichts frei'));
        b.disabled = !z;
        l.appendChild(b);
      });
      var hin = war() && arten().some(function (a) { return a.ab; }) ? akutHinweis() : null;
      if (hin) l.appendChild(hin);
    };
    var waehlen = function (n, ruhig) {
      if (n !== nr) filter = filterNeu();
      nr = n;
      person.wessen();
      if (art().frage) {
        frageStellen(eins('[data-seite="frage"]'), art().frage, {telefon: telefon, weiter: function () { zurZeit(''); }, anfrage: sonstiges ? function () { anfrageZeigen(huelle, eigen, kacheln, 'sonstiges'); } : null});
        zeigen('frage', ruhig);
      } else zurZeit('', ruhig);
    };
    var erste = function (ruhig) {
      var f = fragen();
      Object.keys(antworten).forEach(function (x) { if (f.indexOf(x) < 0) delete antworten[x]; });
      if (f.some(function (x) { return !antworten[x]; })) vorab(ruhig); else auswahl(ruhig);
    };
    var auswahl = function (ruhig) {
      if (!arten().length) { anrufen(ruhig); return; }
      if (arten().length === 1) { waehlen(arten()[0].nr, ruhig); return; }
      listeZeichnen();
      zeigen(1, ruhig);
    };

    // ---- Zeit wählen ----
    var gibtEs = function (z) { return art().zeiten.some(function (x) { return x.platz === z.platz; }); };
    var zeitenZeichnen = function () {
      zStand = JSON.stringify(art().zeiten);
      zeitWahlFilter(eins('.ph-a-wahl'), art().zeiten, nehmen, jetzt(), filter);
    };
    var zurZeit = function (text, ruhig) {
      platz = null;
      if (!art().zeiten.length) { if (arten().some(function (a) { return a.zeiten.length; })) { nr = 0; listeZeichnen(); zeigen(1, ruhig); } else anrufen(ruhig); return; }
      zeitenZeichnen();
      zeigen(2, ruhig);
      eins('.ph-t-meldung').textContent = text;
    };
    var nehmen = function (z) {
      var t = teileZeit(z.beginn);
      platz = z;
      eins('.ph-t-meldung').textContent = '';
      eins('.ph-t-gewaehlt b').textContent = tagLang(t.tag) + ', ' + (art().anruf ? 'ab ' : '') + t.uhr + UHR;
      person.fragen(art().erinnern, t.tag);
      zeigen(3);
    };
    /** Bitte anrufen: nichts frei, oder die Homepage erreicht uns nicht. */
    var anrufen = function (ruhig) {
      var leer = !abgelehnt && frei && roh().length;
      eins('.ph-t-gross').textContent = leer ? 'Online ist gerade nichts frei' : 'Bitte rufen Sie uns an';
      eins('.ph-t-satz').textContent = leer ? 'Bitte rufen Sie uns an.' : 'Online gerade nicht möglich, bitte rufen Sie uns an.';
      zeigen('anruf', ruhig);
    };

    // ---- Für wen? ----
    var gefragt = function () { return eins('.ph-t-vorschlag .ph-t-kasten') !== null; };
    var tippen = function () {
      var ziel = eins('.ph-t-vorschlag'), vorher = gefragt();
      var k = wortKasten(wortsuche(form.elements.text.value, {notfall: frei ? frei.notfall : [], krise: frei ? frei.krise : []}), verneint, telefon, function () { tippen(); form.elements.text.focus(); });
      ziel.textContent = '';
      if (k) { ziel.appendChild(k); if (!vorher) ziel.scrollIntoView({block: 'center'}); }
    };
    var zeitWeg = function () { zurZeit('Diese Zeit ist gerade weg. Bitte wählen Sie eine andere.'); };
    var absenden = async function (d, wann, unsicher) {
      var dieser = lauf, e = 'zu';
      sendet = true;
      try { e = await terminSenden(route, vorrat, frei.schluessel, d, d.platz, form.elements.webseite.value); } catch (x) { e = 'zu'; }
      sendet = false;
      if (dieser !== lauf) return;      // Fenster inzwischen geschlossen
      if (e === 'ok') { fertig(wann); return; }
      vorrat.holen().catch(function () {});
      if (e === 'weg') {
        freiMerk = null;
        await laden();
        if (dieser !== lauf) return;
        roh().forEach(function (a) { a.zeiten = a.zeiten.filter(function (z) { return z.platz !== d.platz; }); });
        zeitWeg();
        return;
      }
      if (e === 'unklar' || unsicher) {
        ungewiss(eins('.ph-t-fertig'), telefon, function () { if (sendet) return false; clearTimeout(uhr); absenden(d, wann, true); });
        abschluss();
        return;
      }
      abgelehnt = true;
      anrufen();
    };
    var buchen = async function () {
      if (sendet) return;
      var knopf = eins('.ph-t-buchen'), p = person.lesen();
      if (!person.pruefen(p)) return;
      if (gefragt()) { eins('.ph-t-vorschlag').scrollIntoView({block: 'center'}); eins('.ph-t-fehlt').textContent = 'Bitte beantworten Sie erst die Frage im Kasten.'; return; }
      if (!gibtEs(platz) && art().zeiten.length) { zeitWeg(); return; }
      knopf.disabled = true;
      knopf.textContent = 'Wird gebucht …';
      await absenden(Object.assign({art: 'buchung', buchung: kennung(), platz: platz.platz}, p, {anlaesse: [], text: form.elements.text.value.trim().slice(0, 120), beratung: false, rezept: false, au: null}, antworten), platz.beginn, false);
      knopf.disabled = false;
      knopf.textContent = 'Termin buchen';
    };
    var fertig = function (wann) {
      var a = art(), vor = regelZu(frei, nr).vor;
      gebucht(eins('.ph-t-fertig'), wann, a.anruf, [['ph-t-vorb', vor], ['ph-t-vorb', a.hinweis === vor ? '' : a.hinweis], ['', a.bogen ? 'Kommt per SMS noch ein Fragebogen, füllen Sie ihn bitte vor dem Termin aus.' : '']]);
      abschluss();
      vergessen();
      uhr = setTimeout(schliessen, VERGESSEN_NACH);
    };
    var abschluss = function () {
      eins('.ph-t-fertig').appendChild(taste('ph-t-zweit', 'Fertig', function () { schliessen(); }));
      zeigen('fertig');
      clearTimeout(uhr);
      uhr = setTimeout(schliessen, VERGESSEN_NACH);
    };
    var schliessen = function () { if (fenster && fenster.open) fenster.close(); else beginnen(); };

    // ---- Rahmen ----
    var vergessen = function () {
      clearTimeout(uhr);
      lauf++;
      form.reset();
      malen();
      nr = 0;
      platz = null;
      filter = filterNeu();
      verneint = {};
      antworten = {};
      abgelehnt = false;
      eins('.ph-t-vorschlag').textContent = eins('.ph-t-meldung').textContent = '';
      person.leeren();
    };
    var anzeigen = function () {
      if (nurNeu && frei && !roh().length) nurNeu = false;      // ?anfrage=neu, aber es gibt keine Terminart für neue Patienten (mehr)
      var da = !!(frei && frei.schluessel && roh().some(function (a) { return a.zeiten.length; }));
      var teil = function (neu) { var l = frei && Array.isArray(frei.arten) ? frei.arten.filter(function (a) { return !!a.neu === neu; }) : []; return {l: l, da: !!(frei && frei.schluessel && l.some(function (a) { return a.zeiten && a.zeiten.length; }))}; };
      if (neuKachel) {
        var n = teil(true), k = neuKachel.querySelector('small');
        neuKachel.disabled = false;
        k.textContent = n.da ? k.getAttribute('data-text') : n.l.length ? 'Zurzeit nichts frei' : 'Bitte rufen Sie uns an';
      }
      if (kachel) {
        var klein = kachel.querySelector('small'), x = teil(false), namen = x.l.map(function (a) { return a.name; });
        kachel.disabled = false;
        klein.textContent = x.da ? namen.slice(0, 3).join(', ') + (namen.length > 3 ? ' und mehr' : '') : x.l.length ? 'Zurzeit nichts frei' : 'Bitte rufen Sie uns an';
      }
      if (sendet || seite === 'fertig' || seite === 3 || abgelehnt) return;      // wer seine Angaben eintippt, wird nicht unterbrochen
      if (!da) { anrufen(true); return; }
      if (seite === 'laden' || (seite === 'anruf' && !Object.keys(antworten).length)) { erste(true); return; }
      if (seite === 'vorab') { if (!fragen().length) erste(true); return; }
      if (seite === 1 && JSON.stringify(arten().map(function (a) { return [a.nr, a.name, a.zeiten[0]]; })) !== lStand) erste(true);
      else if (seite === 2 && JSON.stringify(art().zeiten) !== zStand) zurZeit('', true);
      else if (seite === 'frage' && !art().nr) erste(true);
    };
    var laden = async function () {
      try { var j = await freiLaden(route); if (!j || j.ok !== true || !Array.isArray(j.zeiten)) throw new Error('Antwort'); frei = j; geladen = Date.now(); } catch (e) { if (Date.now() - geladen > BEHALTEN) frei = null; }
      anzeigen();
    };
    var beginnen = function () {
      vergessen();
      zeigen('laden', true);
      laden();
      vorrat.holen().catch(function () {});
    };
    var sichtbar = function () { return box.getClientRects().length > 0; };

    form.querySelector('.ph-af-sperre').disabled = false;
    if (sonstiges) alle('.ph-a-melden').forEach(function (b) { b.hidden = false; b.addEventListener('click', function () { anfrageZeigen(huelle, eigen, kacheln, 'sonstiges'); }); });
    eins('.ph-t-aendern').addEventListener('click', function () { zurZeit(''); });
    eins('.ph-t-zurueck').addEventListener('click', zurueck);
    eins('.ph-t-nochmal').hidden = false;
    eins('.ph-t-nochmal').addEventListener('click', async function () {
      var b = this, vorher = abgelehnt;
      b.disabled = true;
      b.textContent = 'Bitte warten …';
      freiMerk = null;
      vorrat.holen().catch(function () {});
      await laden();
      b.disabled = false;
      b.textContent = 'Noch einmal versuchen';
      if (seite !== 'anruf') eins('.ph-t-titel').focus({preventScroll: true});
      else if (vorher && platz && gibtEs(platz)) zeigen(3);
      else if (vorher && art().zeiten.length) { abgelehnt = false; zeitWeg(); }
      else b.focus();
    });
    form.elements.text.addEventListener('input', function () { eins('.ph-t-fehlt').textContent = ''; tippen(); });
    form.addEventListener('change', malen);
    form.addEventListener('submit', function (e) { e.preventDefault(); if (seite === 3) buchen(); });
    window.addEventListener('pagehide', function () { wache.vergessen(); vergessen(); if (seite !== 'anruf' && seite !== 'laden') zeigen('laden', true); });
    window.addEventListener('pageshow', function (e) { if (e.persisted && sichtbar()) beginnen(); });      // aus dem Zwischenspeicher des Browsers zurück
    setInterval(function () { if (sichtbar() && !document.hidden && !sendet && ['laden', 'fertig'].indexOf(seite) < 0) laden(); }, TERMIN_NEU);
    var hierher = function (teil, neu) {
      if (nurNeu !== !!neu) { nurNeu = !!neu; if (!huelle || !eigen.hidden) beginnen(); }
      if (huelle && eigen.hidden) { von = teil; Array.prototype.forEach.call(huelle.children, function (c) { c.hidden = c !== eigen; }); beginnen(); }
      eins('.ph-t-titel').focus({preventScroll: true});
      if (fenster) fenster.scrollTop = 0; else if (teil !== kacheln) box.scrollIntoView();
    };
    if (kachel) kachel.addEventListener('click', function () { hierher(kacheln); });
    if (neuKachel) neuKachel.addEventListener('click', function () { hierher(kacheln, true); });
    if (huelle) huelle.querySelectorAll('.ph-a-hin').forEach(function (b) { b.hidden = false; b.addEventListener('click', function () { hierher(b.closest('.ph-termin').parentNode); }); });
    box.phTermin = function () { hierher(kacheln); };
    box.phNeu = function () { hierher(kacheln, true); };
    if (fenster) {
      fenster.addEventListener('cancel', function (e) { if (!wache.ist() || !sichtbar()) return; e.preventDefault(); zurueck(); });
      fenster.addEventListener('close', function () { wache.aus(); vergessen(); nurNeu = false; if (huelle) { eigen.hidden = true; kacheln.hidden = false; } });
      box.phOeffnen = function () { if (huelle) laden(); else beginnen(); };
    } else if (!huelle) beginnen(); else laden();
  }

  /** Was der Browser zu einem Terminlink schickt: ein Prüfwert, nie der Code selbst. */
  async function linkWert(code) {
    var h = new Uint8Array(await krypto.subtle.digest('SHA-256', kodierer.encode('praxisherz-terminlink-v1|' + code)));
    return Array.prototype.map.call(h, function (b) { return ('0' + b.toString(16)).slice(-2); }).join('');
  }

  /**
   * Seite /?pb#<Code>: Terminlink der Praxis. Ohne brauchbaren Link, mit einem abgelaufenen oder benutzten bleibt immer der neutrale Satz stehen, den die Seite
   * mitbringt. Name und Terminart stehen hier nie, die Seite kann jeder öffnen, der den Link sieht.
   */
  function terminlinkEinrichten(seite) {
    var ziel = seite.querySelector('.ph-l-ansicht'), code = (String(location.hash).match(/^#([A-Za-z0-9_-]{22})/) || ['', ''])[1];
    window.addEventListener('hashchange', function () { location.reload(); });      // zweiter Link im selben Tab
    if (!ziel || !code || !krypto || !krypto.subtle || typeof Intl === 'undefined') return;
    var route = seite.getAttribute('data-route') || '', telefon = seite.getAttribute('data-telefon') || '', kontakt = seite.getAttribute('data-kontakt') || '';
    var neutral = Array.prototype.slice.call(ziel.childNodes), vorrat = ticketVorrat(route), l = null, wert = '', geladen = 0, ansicht = 'laden', gezeigt = '', filter = filterNeu(), sendet = false, vergeben = {};
    var jetzt = function () { return l ? l.jetzt + (Date.now() - geladen) / 1000 : Date.now() / 1000; };
    var wache = verlaufWache(function () { return !sendet; }, function () { waehlen(''); });
    var anrufen = function (klasse, text) { return telefon ? anrufTaste(telefon, text, klasse) : null; };
    var satz = function (text) { return el('p', 'ph-l-satz', text); };
    var zeigen = function (name, titel, teile, ruhig) {
      ansicht = name;
      ziel.textContent = '';
      if (titel) { var h = el('h1', '', titel); h.tabIndex = -1; ziel.appendChild(h); }
      teile.forEach(function (t) { if (t) ziel.appendChild(t); });
      if (name === 'bestaetigen') wache.an(); else if (name !== 'unklar') wache.aus(name === 'fertig' ? ohneCode : null);
      if (ruhig) return;
      window.scrollTo(0, 0);
      var erste = ziel.querySelector('h1');
      if (erste) { erste.tabIndex = -1; erste.focus({preventScroll: true}); }
    };
    var ohneCode = function () { if (window.history && history.replaceState) history.replaceState(null, '', location.origin + location.pathname + location.search); };
    var zeiten = function () { return l ? l.zeiten.filter(function (z) { return !vergeben[z.platz]; }) : []; };
    var laden = async function () {
      try {
        wert = wert || await linkWert(code);
        var j = await holen(route + '/termin/link', JSON.stringify({link: wert}));
        if (!j || j.ok !== true || !Array.isArray(j.zeiten) || typeof j.bis !== 'number') throw new Error('Antwort');
        l = j;
        geladen = Date.now();
      } catch (e) { if (Date.now() - geladen > BEHALTEN) l = null; }
    };

    // ---- Zeit wählen, oder warum es gerade nicht geht ----
    var waehlen = function (text, ruhig) {
      gezeigt = JSON.stringify([!!l, l && l.bis, zeiten()]);
      if (!l) {
        var b = taste('ph-t-zweit', 'Noch einmal versuchen', async function () { b.disabled = true; b.textContent = 'Bitte warten …'; await laden(); waehlen(''); });
        zeigen('zu', 'Ihr Termin', [satz('Online gerade nicht möglich, bitte rufen Sie uns an.'), tasten([anrufen('ph-t-haupt', telefon), b])], ruhig);
      } else if (!l.bis) {
        zeigen('neutral', '', neutral, ruhig);
      } else if (!zeiten().length) {
        var ende = tagLang(teileZeit(l.bis - 1).tag).replace(/^[^,]*, /, ''), k = el('a', 'ph-t-zweit', 'Um Rückruf bitten');
        k.href = kontakt || '#';
        zeigen('nichts', 'Ihr Termin', [text ? meldung(text) : null, satz('Gerade ist keine passende Zeit frei. Der Link gilt bis zum ' + ende + ', Sie können später noch einmal nachsehen.'), tasten([kontakt ? k : null, anrufen('ph-t-zweit', 'Praxis anrufen')])], ruhig);
      } else {
        var wahl = ruhig && ansicht === 'wahl' ? ziel.querySelector('.ph-l-zeiten') : null;      // beim Nachladen bleiben Stelle und Fokus
        if (wahl) { zeitWahlFilter(wahl, zeiten(), bestaetigen, jetzt(), filter); return; }
        wahl = el('div', 'ph-l-zeiten');
        zeitWahlFilter(wahl, zeiten(), bestaetigen, jetzt(), filter);
        zeigen('wahl', 'Bitte wählen Sie Ihren Termin', [l.anruf ? satz('Wir rufen Sie an. Sie brauchen nicht in die Praxis zu kommen.') : null, text ? meldung(text) : null, wahl, anrufen('ph-t-zweit', 'Nichts dabei? Praxis anrufen')], ruhig);
      }
    };

    // ---- Bestätigen und buchen ----
    var bestaetigen = function (z) {
      var d = {art: 'buchung', buchung: kennung(), platz: z.platz, link: code}, unsicher = false, status = meldung(''), t = teileZeit(z.beginn), wann = el('p', 'ph-l-wann');
      if (l.anruf) wann.appendChild(el('span', '', 'Wir rufen Sie an:'));
      wann.appendChild(el('b', '', tagLang(t.tag) + ', ' + (l.anruf ? 'ab ' : '') + t.uhr + UHR));
      var senden = async function (knopf) {
        if (sendet) return;
        var e = 'zu', vorher = knopf.textContent;
        sendet = true;
        knopf.disabled = true;
        knopf.textContent = 'Wird gebucht …';
        status.textContent = '';
        try { e = await terminSenden(route, vorrat, l.schluessel, d, d.platz, '', wert); } catch (x) { e = 'zu'; }
        if (e === 'ok') {
          sendet = false;
          var k = el('div', 'ph-t-fertig');
          gebucht(k, z.beginn, l.anruf, []);
          zeigen('fertig', '', [k, tasten([taste('ph-t-zweit', 'Fertig', function () { location.assign(location.origin + location.pathname); })])]);
          k.tabIndex = -1;
          k.focus({preventScroll: true});
          return;
        }
        vorrat.holen().catch(function () {});
        if (e === 'unklar' || (unsicher && e !== 'weg')) {
          sendet = false;
          unsicher = true;
          var u = el('div', 'ph-t-fertig');
          ungewiss(u, telefon, function () { if (sendet) return false; senden(u.querySelector('.ph-t-haupt')); });
          zeigen('unklar', '', [u]);
          return;
        }
        if (e === 'weg') vergeben[d.platz] = 1;
        await laden();
        sendet = false;
        if (e === 'weg' || !l || !l.bis) { waehlen(e === 'weg' ? 'Diese Zeit ist gerade weg.' + (zeiten().length ? ' Bitte wählen Sie eine andere.' : '') : ''); return; }
        knopf.disabled = false;
        knopf.textContent = vorher;
        status.textContent = 'Das hat gerade nicht geklappt. Bitte versuchen Sie es noch einmal oder rufen Sie uns an.';
      };
      var ja = taste('ph-t-haupt', 'Termin buchen', function () { senden(ja); });
      zeigen('bestaetigen', 'Passt diese Zeit?', [wann, status, tasten([ja, taste('ph-t-zweit', 'Andere Zeit', function () { waehlen(''); })])]);
    };

    zeigen('laden', 'Ihr Termin', [satz('Freie Zeiten werden geladen …')], true);
    vorrat.holen().catch(function () {});
    laden().then(function () { waehlen('', true); });
    setInterval(async function () {
      if (document.hidden || sendet || ['wahl', 'nichts', 'zu'].indexOf(ansicht) < 0) return;
      await laden();
      if (!sendet && ['wahl', 'nichts', 'zu'].indexOf(ansicht) >= 0 && JSON.stringify([!!l, l && l.bis, zeiten()]) !== gezeigt) waehlen('', true);
    }, TERMIN_NEU);
  }

  /**
   * Direktlink zur Homepage: ?anfrage=akut öffnet den Akuttermin, ?anfrage=termin „Termin buchen“ (ab 0.19.0), ?anfrage=neu den Termin für neue Patienten (ab 0.22.0), ?anfrage=kontakt das Anliegen „Sonstiges“; was es gerade nicht gibt, zeigt stattdessen die
   * Auswahl. Entschieden wird nur hier im Browser, die Seite kann aus einem Zwischenspeicher kommen. oeffnen = Fenster öffnen; null = es gibt keines.
   */
  function direktlink(fenster, oeffnen) {
    var ziel = (location.search.match(/[?&]anfrage=(akut|termin|neu|kontakt)(?=&|$)/) || [])[1];
    if (!ziel) return;
    var kacheln = '.ph-anfrage:not(.ph-termin)', akut = '.ph-termin:not(.ph-arten)', passt = ziel === 'akut' ? akut : ziel === 'termin' || ziel === 'neu' ? '.ph-arten' : kacheln, wo = oeffnen ? fenster : null;
    if (!wo) {                         // Kurzcode auf der Seite: dorthin springen
      var da = Array.prototype.filter.call(document.querySelectorAll('.ph-anfrage'), function (x) { return !x.closest('dialog'); });
      wo = da.filter(function (x) { return x.matches(passt); })[0] || da[0];
      wo = wo && (wo.closest('.ph-af-huelle') || wo);
    }
    var eins = function (s) { return !wo ? null : wo.matches(s) ? wo : wo.querySelector(s); };
    if (!wo || (ziel === 'kontakt' && !eins(kacheln))) return;   // nur der Akuttermin: Wer Kontakt sucht, bleibt auf der Seite
    // Aus der Adresse nehmen: „Zurück“, Neuladen und Lesezeichen führen auf die normale Seite. Mit origin, weil „//praxis/“ allein als fremder Rechner gälte
    if (window.history && history.replaceState) history.replaceState(history.state, '', location.origin + location.pathname + location.search.replace(/([?&])anfrage=[^&]*(&|$)/, function (x, vor, nach) { return nach ? vor : ''; }) + location.hash);
    if (oeffnen) oeffnen(); else wo.scrollIntoView();
    var t = eins(akut), w = eins('.ph-arten');
    if (ziel === 'akut') { if (t && t.phAkut) t.phAkut(); return; }
    if (ziel === 'termin') { if (w && w.phTermin) w.phTermin(); return; }
    if (ziel === 'neu') { if (w && w.phNeu) w.phNeu(); return; }
    if (t && t.phAnfrage) t.phAnfrage('sonstiges');
    var i = wo.querySelector('input[name="art"][value="sonstiges"]'), teil = wo.querySelector('.ph-af-teil[data-art="sonstiges"]');
    if (!i || i.disabled || !teil) return;
    if (!i.checked) { i.checked = true; i.dispatchEvent(new Event('change', {bubbles: true})); }
    teil.scrollIntoView();
    teil.querySelector('textarea').focus({preventScroll: true});
  }

  // ---- Andere Sprachen und „Ich bin da“ (ab 0.20.0) --------------------------------------------------------------------------
  // Übersetzt wird erst in der Anzeige: Das Formular rechnet und schickt weiter deutsch, die Praxis liest deutsch. Nur, wenn die Praxis es eingeschaltet hat (termin/frei: sprachen).
  var SPRACHEN = [['de', 'Deutsch'], ['en', 'English'], ['tr', 'Türkçe'], ['uk', 'Українська'], ['ru', 'Русский']];
  /** Feste Übersetzungen: deutscher Text → Englisch, Türkisch, Ukrainisch, Russisch. Was hier fehlt (eigene Texte der Praxis), bleibt deutsch. */
  var UEBERSETZT = {
    'Notfall?': ['Emergency?', 'Acil durum mu?', 'Невідкладний стан?', 'Неотложное состояние?'],
    'Brustschmerz oder plötzliche starke Atemnot': ['Chest pain or sudden severe shortness of breath', 'Göğüs ağrısı veya ani şiddetli nefes darlığı', 'Біль у грудях або раптова сильна задишка', 'Боль в груди или внезапная сильная одышка'],
    'Ist das jetzt ein Notfall?': ['Is this an emergency right now?', 'Bu şu anda acil bir durum mu?', 'Це зараз невідкладний стан?', 'Это сейчас неотложное состояние?'],
    'Dann rufen Sie bitte sofort 112 an. Warten Sie nicht auf einen Termin.': ['Then please call 112 immediately. Do not wait for an appointment.', 'O zaman lütfen hemen 112\'yi arayın. Randevu beklemeyin.', 'Тоді негайно телефонуйте 112. Не чекайте на прийом.', 'Тогда немедленно звоните 112. Не ждите приёма.'],
    '112 anrufen': ['Call 112', '112\'yi ara', 'Зателефонувати 112', 'Позвонить 112'],
    'Nein, kein Notfall': ['No, not an emergency', 'Hayır, acil değil', 'Ні, не невідкладний стан', 'Нет, не экстренный случай'],
    'Sie sind nicht allein.': ['You are not alone.', 'Yalnız değilsiniz.', 'Ви не самі.', 'Вы не одни.'],
    'Bei Gefahr rufen Sie bitte 112 an. Reden können Sie jederzeit, kostenlos: Telefonseelsorge 0800 111 0 111.': ['If you are in danger, please call 112. You can talk to someone at any time, free of charge: helpline 0800 111 0 111 (in German).', 'Tehlike varsa lütfen 112\'yi arayın. Her zaman ücretsiz konuşabilirsiniz: 0800 111 0 111 (Almanca).', 'У разі небезпеки телефонуйте 112. Поговорити можна будь-коли й безкоштовно: 0800 111 0 111 (німецькою).', 'При опасности звоните 112. Поговорить можно в любое время и бесплатно: 0800 111 0 111 (на немецком).'],
    '0800 111 0 111 anrufen': ['Call 0800 111 0 111', '0800 111 0 111\'i ara', 'Зателефонувати 0800 111 0 111', 'Позвонить 0800 111 0 111'],
    'Praxis anrufen': ['Call the practice', 'Muayenehaneyi ara', 'Зателефонувати до практики', 'Позвонить в праксис'],
    'Weiter zum Termin': ['Continue to the appointment', 'Randevuya devam et', 'Далі до запису', 'Далее к записи'],
    'Ich bin neu in der Praxis': ['I am new to the practice', 'Muayenehanede yeniyim', 'Я вперше у цій практиці', 'Я впервые в этом праксисе'],
    'Termin zur Erstvorstellung': ['First appointment', 'İlk tanışma randevusu', 'Перший прийом', 'Первый приём'],
    'für neue Patienten': ['for new patients', 'yeni hastalar için', 'для нових пацієнтів', 'для новых пациентов'],
    'Kurz vorab': ['First a quick question', 'Önce kısa bir soru', 'Спершу коротке запитання', 'Сначала короткий вопрос'],
    'Wie sind Sie versichert?': ['How are you insured?', 'Nasıl sigortalısınız?', 'Як ви застраховані?', 'Как вы застрахованы?'],
    'gesetzlich': ['statutory health insurance', 'yasal sigortalı', 'державне страхування', 'государственная страховка'],
    'privat oder Selbstzahler': ['private or self-paying', 'özel sigortalı veya kendi ödeyen', 'приватне або оплачую самостійно', 'частная или оплачиваю самостоятельно'],
    'Waren Sie in diesem Quartal (seit 1. Januar) schon bei uns?': ['Have you already been here this quarter (since 1 January)?', 'Bu üç aylık dönemde (1 Ocak\'tan beri) bize geldiniz mi?', 'Чи були ви в нас у цьому кварталі (з 1 січня)?', 'Вы уже были у нас в этом квартале (с 1 января)?'],
    'Waren Sie in diesem Quartal (seit 1. April) schon bei uns?': ['Have you already been here this quarter (since 1 April)?', 'Bu üç aylık dönemde (1 Nisan\'dan beri) bize geldiniz mi?', 'Чи були ви в нас у цьому кварталі (з 1 квітня)?', 'Вы уже были у нас в этом квартале (с 1 апреля)?'],
    'Waren Sie in diesem Quartal (seit 1. Juli) schon bei uns?': ['Have you already been here this quarter (since 1 July)?', 'Bu üç aylık dönemde (1 Temmuz\'dan beri) bize geldiniz mi?', 'Чи були ви в нас у цьому кварталі (з 1 липня)?', 'Вы уже были у нас в этом квартале (с 1 июля)?'],
    'Waren Sie in diesem Quartal (seit 1. Oktober) schon bei uns?': ['Have you already been here this quarter (since 1 October)?', 'Bu üç aylık dönemde (1 Ekim\'den beri) bize geldiniz mi?', 'Чи були ви в нас у цьому кварталі (з 1 жовтня)?', 'Вы уже были у нас в этом квартале (с 1 октября)?'],
    'Bei akuten Beschwerden: Ich bin akut krank': ['Acute complaints: I am ill now', 'Akut şikâyetlerde: Şu anda hastayım', 'Гострі скарги: я зараз хворію', 'Острые жалобы: я сейчас болею'],
    'Bei akuten Beschwerden rufen Sie uns bitte an.': ['If you have acute complaints, please call us.', 'Akut şikâyetleriniz varsa lütfen bizi arayın.', 'При гострих скаргах, будь ласка, зателефонуйте нам.', 'При острых жалобах, пожалуйста, позвоните нам.'],
    'Kommt per SMS noch ein Fragebogen, füllen Sie ihn bitte vor dem Termin aus.': ['If you also receive a questionnaire by text message, please fill it in before the appointment.', 'SMS ile bir form da gelirse lütfen randevudan önce doldurun.', 'Якщо в SMS надійде ще й анкета, заповніть її, будь ласка, до прийому.', 'Если по SMS придёт ещё и анкета, заполните её, пожалуйста, до приёма.'],
    'Akuttermin': ['Urgent appointment', 'Acil randevu', 'Терміновий прийом', 'Срочный приём'],
    'Praxis bewerten': ['Rate the practice', 'Muayenehaneyi değerlendir', 'Оцінити практику', 'Оценить праксис'],
    'Termin buchen': ['Book appointment', 'Randevu al', 'Записатися', 'Записаться'],
    'Bitte rufen Sie uns an': ['Please call us', 'Lütfen bizi arayın', 'Будь ласка, зателефонуйте нам', 'Пожалуйста, позвоните нам'],
    'Bitte rufen Sie uns an.': ['Please call us.', 'Lütfen bizi arayın.', 'Будь ласка, зателефонуйте нам.', 'Пожалуйста, позвоните нам.'],
    'Online gerade nicht möglich, bitte rufen Sie uns an.': ['Not possible online right now, please call us.', 'Şu anda çevrimiçi mümkün değil, lütfen bizi arayın.', 'Зараз онлайн неможливо, будь ласка, зателефонуйте нам.', 'Сейчас онлайн невозможно, пожалуйста, позвоните нам.'],
    'Online ist gerade nichts frei': ['Nothing is free online right now', 'Şu anda çevrimiçi boş saat yok', 'Зараз онлайн немає вільного часу', 'Сейчас онлайн нет свободного времени'],
    'Zurzeit nichts frei': ['Nothing free at the moment', 'Şu anda boş saat yok', 'Наразі немає вільного часу', 'Сейчас нет свободного времени'],
    'Praxis geschlossen? Ärztlicher Bereitschaftsdienst:': ['Practice closed? On-call medical service:', 'Muayenehane kapalı mı? Nöbetçi doktor hizmeti:', 'Практика зачинена? Чергова медична служба:', 'Праксис закрыт? Дежурная медицинская служба:'],
    'Noch einmal versuchen': ['Try again', 'Tekrar dene', 'Спробувати ще раз', 'Попробовать ещё раз'],
    'Freie Zeiten werden geladen …': ['Loading free times …', 'Boş saatler yükleniyor …', 'Завантажуємо вільний час …', 'Загружаем свободное время …'],
    'Nur für akute Beschwerden, keine anderen Anliegen.': ['Only for acute complaints, nothing else.', 'Sadece akut şikâyetler için, başka konular için değil.', 'Лише для гострих скарг, не для інших питань.', 'Только при острых жалобах, не для других вопросов.'],
    'Worum geht es?': ['What is it about?', 'Şikâyetiniz nedir?', 'Що вас турбує?', 'Что вас беспокоит?'],
    'Mehreres möglich': ['You can choose more than one', 'Birden fazla seçilebilir', 'Можна вибрати кілька', 'Можно выбрать несколько'],
    'Oder schreiben Sie es kurz:': ['Or write it briefly:', 'Veya kısaca yazın:', 'Або напишіть коротко:', 'Или напишите коротко:'],
    'zum Beispiel: Ohr tut weh': ['for example: my ear hurts', 'örneğin: kulağım ağrıyor', 'наприклад: болить вухо', 'например: болит ухо'],
    'Bitte ohne Namen.': ['Please no names.', 'Lütfen isim yazmayın.', 'Будь ласка, без імен.', 'Пожалуйста, без имён.'],
    'Brauchen Sie zusätzlich etwas?': ['Do you need anything else?', 'Başka bir şeye ihtiyacınız var mı?', 'Вам потрібно ще щось?', 'Вам нужно что-то ещё?'],
    'Freiwillig': ['Optional', 'İsteğe bağlı', 'За бажанням', 'По желанию'],
    'Rezept': ['Prescription', 'Reçete', 'Рецепт', 'Рецепт'],
    'nur für die akuten Beschwerden': ['only for the acute complaints', 'sadece akut şikâyetler için', 'лише для гострих скарг', 'только при острых жалобах'],
    'Krankschreibung': ['Sick note', 'Hastalık raporu', 'Лікарняний', 'Больничный'],
    'AU für die Arbeit': ['for work', 'iş için', 'для роботи', 'для работы'],
    'Weiter': ['Continue', 'Devam', 'Далі', 'Далее'],
    'Zurück': ['Back', 'Geri', 'Назад', 'Назад'],
    'Praxis soll sich melden': ['Practice should contact me', 'Muayenehane beni arasın', 'Нехай практика зв’яжеться зі мною', 'Пусть праксис свяжется со мной'],
    'per Anruf oder SMS': ['by phone or text message', 'telefon veya SMS ile', 'дзвінком або SMS', 'звонком или SMS'],
    'Dafür brauchen Sie keinen Termin.': ['You do not need an appointment for this.', 'Bunun için randevuya gerek yok.', 'Для цього запис не потрібен.', 'Для этого запись не нужна.'],
    'Meinen Sie das?': ['Do you mean this?', 'Bunu mu demek istediniz?', 'Ви маєте на увазі це?', 'Вы имеете в виду это?'],
    'Von wann bis wann?': ['From when until when?', 'Hangi tarihten hangi tarihe kadar?', 'З якого по який день?', 'С какого по какой день?'],
    'Krankschreibung: von wann bis wann?': ['Sick note: from when until when?', 'Hastalık raporu: hangi tarihten hangi tarihe kadar?', 'Лікарняний: з якого по який день?', 'Больничный: с какого по какой день?'],
    'Ersten und letzten Tag antippen. Nur ein Tag? Einmal antippen.': ['Tap the first and the last day. Only one day? Tap once.', 'İlk ve son güne dokunun. Sadece bir gün mü? Bir kez dokunun.', 'Торкніться першого й останнього дня. Лише один день? Торкніться один раз.', 'Нажмите на первый и последний день. Только один день? Нажмите один раз.'],
    'Frühestens 3 Tage vor dem Termin, höchstens 14 Tage.': ['At the earliest 3 days before the appointment, 14 days at most.', 'En erken randevudan 3 gün önce, en fazla 14 gün.', 'Не раніше ніж за 3 дні до прийому, щонайбільше 14 днів.', 'Не раньше чем за 3 дня до приёма, не более 14 дней.'],
    '1 Tag': ['1 day', '1 gün', '1 день', '1 день'],
    'Ihr Termin ist an einem anderen Tag. Bitte prüfen Sie die Tage der Krankschreibung.': ['Your appointment is on a different day. Please check the days of the sick note.', 'Randevunuz başka bir gün. Lütfen raporun günlerini kontrol edin.', 'Ваш прийом в інший день. Перевірте дні лікарняного.', 'Ваш приём в другой день. Проверьте дни больничного.'],
    'Ihr Wunsch. Ob und wie lange, entscheidet die Ärztin oder der Arzt.': ['This is your request. The doctor decides whether and for how long.', 'Bu sizin isteğiniz. Olup olmayacağına ve süresine doktor karar verir.', 'Це ваше побажання. Чи надати й на скільки, вирішує лікар.', 'Это ваше пожелание. Дать ли и на сколько, решает врач.'],
    'Bitte beantworten Sie erst die Frage im Kasten.': ['Please answer the question in the box first.', 'Lütfen önce kutudaki soruyu yanıtlayın.', 'Спершу дайте відповідь на запитання в рамці.', 'Сначала ответьте на вопрос в рамке.'],
    'Bitte tippen Sie an, worum es geht, oder schreiben Sie es kurz.': ['Please tap what it is about, or write it briefly.', 'Lütfen şikâyetinize dokunun veya kısaca yazın.', 'Виберіть, що вас турбує, або напишіть коротко.', 'Выберите, что вас беспокоит, или напишите коротко.'],
    'Nur wenn Sie es brauchen: Rezept oder Krankschreibung antippen. Sonst noch einmal auf „Weiter“.': ['Only if you need it: tap prescription or sick note. Otherwise tap “Continue” again.', 'Yalnızca ihtiyacınız varsa reçete veya hastalık raporuna dokunun. Yoksa yeniden “Devam”a dokunun.', 'Лише якщо потрібно: торкніться «Рецепт» або «Лікарняний». Інакше ще раз натисніть «Далі».', 'Только если нужно: нажмите «Рецепт» или «Больничный». Иначе ещё раз нажмите «Далее».'],
    'Bitte tippen Sie im Kalender an, von wann bis wann.': ['Please tap in the calendar from when until when.', 'Lütfen takvimde ilk ve son güne dokunun.', 'Позначте в календарі, з якого по який день.', 'Отметьте в календаре, с какого по какой день.'],
    'Ihr nächster freier Termin': ['Your next free appointment', 'Size en yakın boş randevu', 'Найближчий вільний час', 'Ближайшее свободное время'],
    'Diesen nehmen': ['Take this one', 'Bunu al', 'Вибрати цей', 'Выбрать это'],
    'Auch möglich': ['Also possible', 'Bu da olur', 'Також можливо', 'Также возможно'],
    'Andere Zeit': ['Other time', 'Başka saat', 'Інший час', 'Другое время'],
    'Zeit wählen': ['Choose a time', 'Saat seçin', 'Виберіть час', 'Выберите время'],
    'Für wen?': ['Who is it for?', 'Kimin için?', 'Для кого?', 'Для кого?'],
    'Für mich': ['For me', 'Benim için', 'Для мене', 'Для меня'],
    'Für mein Kind': ['For my child', 'Çocuğum için', 'Для моєї дитини', 'Для моего ребёнка'],
    'Für jemand anderen': ['For someone else', 'Başkası için', 'Для іншої людини', 'Для другого человека'],
    'Vorname': ['First name', 'Ad', 'Ім’я', 'Имя'],
    'Nachname': ['Last name', 'Soyad', 'Прізвище', 'Фамилия'],
    'Geburtsdatum': ['Date of birth', 'Doğum tarihi', 'Дата народження', 'Дата рождения'],
    'Handynummer für die SMS': ['Mobile number for the text message', 'SMS için cep telefonu numarası', 'Номер мобільного для SMS', 'Номер мобильного для SMS'],
    'Möchten Sie per SMS an den Termin erinnert werden?': ['Would you like a text message reminder of your appointment?', 'Randevunuz SMS ile hatırlatılsın mı?', 'Бажаєте отримати SMS-нагадування про прийом?', 'Хотите получить SMS-напоминание о приёме?'],
    'Tag': ['Day', 'Gün', 'День', 'День'],
    'Monat': ['Month', 'Ay', 'Місяць', 'Месяц'],
    'Jahr': ['Year', 'Yıl', 'Рік', 'Год'],
    'ändern': ['change', 'değiştir', 'змінити', 'изменить'],
    'Ich willige ein, dass diese Angaben verschlüsselt an die Praxis übertragen und dort bearbeitet werden.': ['I agree that this information is sent to the practice in encrypted form and processed there.', 'Bu bilgilerin şifreli olarak muayenehaneye iletilmesini ve orada işlenmesini kabul ediyorum.', 'Я погоджуюся, що ці дані буде зашифровано передано до практики й там оброблено.', 'Я согласен (согласна), чтобы эти данные были переданы в праксис в зашифрованном виде и там обработаны.'],
    'Datenschutzerklärung': ['Privacy policy', 'Gizlilik bildirimi', 'Захист даних', 'Защита данных'],
    'Bitte den Vornamen eintragen.': ['Please enter the first name.', 'Lütfen adı girin.', 'Введіть ім’я.', 'Введите имя.'],
    'Bitte den Nachnamen eintragen.': ['Please enter the last name.', 'Lütfen soyadı girin.', 'Введіть прізвище.', 'Введите фамилию.'],
    'Bitte Tag, Monat und Jahr eintragen, zum Beispiel 01 04 1970.': ['Please enter day, month and year, for example 01 04 1970.', 'Lütfen gün, ay ve yılı girin, örneğin 01 04 1970.', 'Введіть день, місяць і рік, наприклад 01 04 1970.', 'Введите день, месяц и год, например 01 04 1970.'],
    'Bitte eine Handynummer eintragen (beginnt mit 015, 016 oder 017).': ['Please enter a German mobile number (starts with 015, 016 or 017).', 'Lütfen bir Alman cep telefonu numarası girin (015, 016 veya 017 ile başlar).', 'Введіть німецький номер мобільного (починається з 015, 016 або 017).', 'Введите немецкий номер мобильного (начинается с 015, 016 или 017).'],
    'Bitte ankreuzen, sonst dürfen wir Ihre Angaben nicht annehmen.': ['Please tick this box, otherwise we may not accept your information.', 'Lütfen işaretleyin, aksi hâlde bilgilerinizi kabul edemeyiz.', 'Поставте позначку, інакше ми не можемо прийняти ваші дані.', 'Поставьте отметку, иначе мы не можем принять ваши данные.'],
    'Wird gebucht …': ['Booking …', 'Kaydediliyor …', 'Записуємо …', 'Записываем …'],
    'Ihr Termin:': ['Your appointment:', 'Randevunuz:', 'Ваш запис:', 'Ваша запись:'],
    'Wir rufen Sie an:': ['We will call you:', 'Sizi arayacağız:', 'Ми вам зателефонуємо:', 'Мы вам позвоним:'],
    'Sie bekommen eine SMS. Damit können Sie auch absagen.': ['You will get a text message. You can also use it to cancel.', 'Bir SMS alacaksınız. Onunla iptal de edebilirsiniz.', 'Ви отримаєте SMS. Через неї можна й скасувати запис.', 'Вы получите SMS. Через неё можно и отменить запись.'],
    'In den Handykalender': ['Add to phone calendar', 'Telefon takvimine ekle', 'Додати в календар телефона', 'Добавить в календарь телефона'],
    'Ändert sich der Termin, bitte auch dort ändern.': ['If the appointment changes, please change it there too.', 'Randevu değişirse lütfen orada da değiştirin.', 'Якщо час зміниться, змініть його і там.', 'Если время изменится, измените его и там.'],
    'Wir wissen nicht, ob es geklappt hat.': ['We do not know whether it worked.', 'İşlemin başarılı olup olmadığını bilmiyoruz.', 'Ми не знаємо, чи все вийшло.', 'Мы не знаем, всё ли получилось.'],
    'Bitte versuchen Sie es noch einmal. Doppelt gebucht wird dabei nichts.': ['Please try again. Nothing will be booked twice.', 'Lütfen tekrar deneyin. İki kez kayıt yapılmaz.', 'Спробуйте ще раз. Подвійного запису не буде.', 'Попробуйте ещё раз. Двойной записи не будет.'],
    'Bitte warten …': ['Please wait …', 'Lütfen bekleyin …', 'Зачекайте …', 'Подождите …'],
    'Kommt keine SMS, rufen Sie uns bitte an.': ['If you do not get a text message, please call us.', 'SMS gelmezse lütfen bizi arayın.', 'Якщо SMS не надійде, зателефонуйте нам.', 'Если SMS не придёт, позвоните нам.'],
    'Fertig': ['Done', 'Tamam', 'Готово', 'Готово'],
    'Ja': ['Yes', 'Evet', 'Так', 'Да'],
    'Nein': ['No', 'Hayır', 'Ні', 'Нет'],
    'Anrufen': ['Call', 'Ara', 'Зателефонувати', 'Позвонить'],
    'Anfrage schicken': ['Send a request', 'Talep gönder', 'Надіслати запит', 'Отправить запрос'],
    'Antwort ändern': ['Change answer', 'Yanıtı değiştir', 'Змінити відповідь', 'Изменить ответ'],
    'Bitte rufen Sie uns an, dann finden wir den richtigen Termin.': ['Please call us and we will find the right appointment.', 'Lütfen bizi arayın, uygun randevuyu buluruz.', 'Зателефонуйте нам, і ми знайдемо потрібний час.', 'Позвоните нам, и мы найдём нужное время.'],
    'Was für ein Termin?': ['What kind of appointment?', 'Ne tür bir randevu?', 'Який прийом?', 'Какой приём?'],
    'Wann passt es Ihnen?': ['When does it suit you?', 'Size ne zaman uyar?', 'Коли вам зручно?', 'Когда вам удобно?'],
    'Tageszeit': ['Time of day', 'Günün saati', 'Час доби', 'Время дня'],
    'Egal': ['Any', 'Fark etmez', 'Будь-коли', 'Всё равно'],
    'Vormittags': ['Morning', 'Öğleden önce', 'До обіду', 'До обеда'],
    'Nachmittags': ['Afternoon', 'Öğleden sonra', 'Після обіду', 'После обеда'],
    'Datum wählen': ['Choose a date', 'Tarih seçin', 'Вибрати дату', 'Выбрать дату'],
    'Datum aufheben': ['Clear date', 'Tarihi kaldır', 'Скасувати дату', 'Сбросить дату'],
    'Mehr Tage zeigen': ['Show more days', 'Daha fazla gün göster', 'Показати більше днів', 'Показать больше дней'],
    'Dazu ist gerade nichts frei. Am nächsten dran:': ['Nothing is free for this right now. Closest match:', 'Buna uygun boş saat yok. En yakını:', 'На це зараз немає вільного часу. Найближче:', 'На это сейчас нет свободного времени. Ближайшее:'],
    'Diese Zeit ist gerade weg. Bitte wählen Sie eine andere.': ['This time has just been taken. Please choose another one.', 'Bu saat az önce alındı. Lütfen başka bir saat seçin.', 'Цей час щойно зайняли. Виберіть інший.', 'Это время только что заняли. Выберите другое.'],
    'Möchten Sie uns etwas dazu sagen?': ['Would you like to tell us anything about it?', 'Eklemek istediğiniz bir şey var mı?', 'Хочете щось додати?', 'Хотите что-нибудь добавить?'],
    'freiwillig': ['optional', 'isteğe bağlı', 'за бажанням', 'по желанию'],
    'Erkältung oder Husten': ['Cold or cough', 'Soğuk algınlığı veya öksürük', 'Застуда або кашель', 'Простуда или кашель'],
    'Halsschmerzen': ['Sore throat', 'Boğaz ağrısı', 'Біль у горлі', 'Боль в горле'],
    'Fieber': ['Fever', 'Ateş', 'Температура', 'Температура'],
    'Durchfall oder Erbrechen': ['Diarrhoea or vomiting', 'İshal veya kusma', 'Пронос або блювання', 'Понос или рвота'],
    'Bauchschmerzen': ['Abdominal pain', 'Karın ağrısı', 'Біль у животі', 'Боль в животе'],
    'Rücken- oder Gelenkschmerzen': ['Back or joint pain', 'Sırt veya eklem ağrısı', 'Біль у спині або суглобах', 'Боль в спине или суставах'],
    'Kopfschmerzen': ['Headache', 'Baş ağrısı', 'Головний біль', 'Головная боль'],
    'Brennen beim Wasserlassen': ['Burning when urinating', 'İdrar yaparken yanma', 'Печіння при сечовипусканні', 'Жжение при мочеиспускании'],
    'Schwindel oder Blutdruck': ['Dizziness or blood pressure', 'Baş dönmesi veya tansiyon', 'Запаморочення або тиск', 'Головокружение или давление'],
    'Hautausschlag oder Insektenstich': ['Skin rash or insect bite', 'Deri döküntüsü veya böcek ısırığı', 'Висип або укус комахи', 'Сыпь или укус насекомого'],
    'Ohr oder Auge': ['Ear or eye', 'Kulak veya göz', 'Вухо або око', 'Ухо или глаз'],
    'Kleine Verletzung': ['Minor injury', 'Küçük yaralanma', 'Невелика травма', 'Небольшая травма'],
    'Etwas anderes Akutes': ['Something else acute', 'Başka bir akut şikâyet', 'Інша гостра скарга', 'Другая острая жалоба'],
    'Sie haben einen Termin?': ['Do you have an appointment?', 'Randevunuz var mı?', 'У вас є запис?', 'У вас есть запись?'],
    'Hier anmelden und Platz nehmen.': ['Check in here and take a seat.', 'Buradan kaydolun ve oturun.', 'Зареєструйтеся тут і сідайте.', 'Отметьтесь здесь и присаживайтесь.'],
    'Ich bin da': ['I am here', 'Geldim', 'Я тут', 'Я здесь'],
    'Wird gesendet …': ['Sending …', 'Gönderiliyor …', 'Надсилаємо …', 'Отправляем …'],
    'Danke. Bitte nehmen Sie Platz.': ['Thank you. Please take a seat.', 'Teşekkürler. Lütfen oturun.', 'Дякуємо. Сідайте, будь ласка.', 'Спасибо. Присаживайтесь, пожалуйста.'],
    'Neues Quartal, keinen Termin oder neu hier? Bitte kommen Sie mit Ihrer Versichertenkarte zum Empfang.': ['New quarter, no appointment or new here? Please come to the reception desk with your insurance card.', 'Yeni çeyrek dönem, randevunuz yok mu veya ilk kez mi geldiniz? Lütfen sigorta kartınızla danışmaya gelin.', 'Новий квартал, немає запису або ви тут уперше? Підійдіть з карткою страхування до реєстратури.', 'Новый квартал, нет записи или вы здесь впервые? Подойдите с картой страхования к регистратуре.'],
    'Das hat nicht geklappt. Bitte kommen Sie zum Empfang.': ['That did not work. Please come to the reception desk.', 'Olmadı. Lütfen danışmaya gelin.', 'Не вийшло. Будь ласка, підійдіть до реєстратури.', 'Не получилось. Пожалуйста, подойдите к регистратуре.'],
    'Bitte scannen Sie den Aushang in der Praxis.': ['Please scan the notice at the practice.', 'Lütfen muayenehanedeki kodu okutun.', 'Будь ласка, відскануйте код у практиці.', 'Пожалуйста, отсканируйте код в праксисе.'],
    'Anfrage an die Praxis': ['Request to the practice', 'Muayenehaneye talep', 'Запит до практики', 'Запрос в праксис'],
    'Wie können wir Ihnen helfen?': ['How can we help you?', 'Size nasıl yardımcı olabiliriz?', 'Чим ми можемо вам допомогти?', 'Чем мы можем вам помочь?'],
    'Mehreres möglich.': ['You can choose more than one.', 'Birden fazla seçebilirsiniz.', 'Можна вибрати кілька.', 'Можно выбрать несколько.'],
    'Ich bin akut krank': ['I have become ill', 'Aniden hastalandım', 'Я раптово захворів або захворіла', 'Я внезапно заболел или заболела'],
    'Andere Termine': ['Other appointments', 'Diğer randevular', 'Інші записи', 'Другие записи'],
    'z. B. Vorsorge oder Impfung, öffnet neue Seite': ['e.g. check-up or vaccination, opens a new page', 'örn. kontrol veya aşı, yeni sayfa açılır', 'напр. профогляд або щеплення, відкриє нову сторінку', 'напр. профосмотр или прививка, откроет новую страницу'],
    'öffnet die Terminbuchung in neuer Seite': ['opens appointment booking in a new page', 'randevu sayfasını yeni sayfada açar', 'відкриває запис на новій сторінці', 'открывает запись на новой странице'],
    'Folgerezept anfragen': ['Request a repeat prescription', 'Tekrar reçetesi isteyin', 'Запит на повторний рецепт', 'Запрос повторного рецепта'],
    'Überweisung': ['Referral', 'Sevk', 'Направлення', 'Направление'],
    'zu einer oder mehreren Fachrichtungen': ['to one or more specialists', 'bir veya birden fazla uzmanlık alanına', 'до одного або кількох фахівців', 'к одному или нескольким специалистам'],
    'Sonstiges': ['Other', 'Diğer', 'Інше', 'Другое'],
    'Nachricht an die Praxis': ['Message to the practice', 'Muayenehaneye mesaj', 'Повідомлення до практики', 'Сообщение в праксис'],
    'Lob, Kritik, Anregungen – anonym, öffnet in neuer Seite': ['Praise, criticism, suggestions – anonymous, opens a new page', 'Övgü, eleştiri, öneri – anonim, yeni sayfa açılır', 'Похвала, критика, ідеї – анонімно, на новій сторінці', 'Похвала, критика, идеи – анонимно, на новой странице'],
    'Telefon für Rückfragen': ['Phone number for questions', 'Sorular için telefon', 'Телефон для уточнень', 'Телефон для уточнений'],
    'Rezept – welche Medikamente?': ['Prescription – which medicines?', 'Reçete – hangi ilaçlar?', 'Рецепт – які ліки?', 'Рецепт – какие лекарства?'],
    'Name, z. B. Ramipril': ['Name, e.g. Ramipril', 'Adı, örn. Ramipril', 'Назва, напр. Ramipril', 'Название, напр. Ramipril'],
    'Medikament': ['Medicine', 'İlaç', 'Ліки', 'Лекарство'],
    'Stärke, z. B. 5 mg': ['Strength, e.g. 5 mg', 'Doz, örn. 5 mg', 'Дозування, напр. 5 mg', 'Дозировка, напр. 5 mg'],
    'Stärke': ['Strength', 'Doz', 'Дозування', 'Дозировка'],
    'Packung, z. B. N3': ['Pack size, e.g. N3', 'Paket, örn. N3', 'Упаковка, напр. N3', 'Упаковка, напр. N3'],
    'Packungsgröße': ['Pack size', 'Paket boyutu', 'Розмір упаковки', 'Размер упаковки'],
    'Medikament entfernen': ['Remove medicine', 'İlacı kaldır', 'Прибрати ліки', 'Убрать лекарство'],
    '+ weiteres Medikament': ['+ another medicine', '+ başka ilaç', '+ ще одні ліки', '+ ещё одно лекарство'],
    'Wie möchten Sie das Rezept?': ['How would you like to receive the prescription?', 'Reçeteyi nasıl almak istersiniz?', 'Як ви бажаєте отримати рецепт?', 'Как вы хотите получить рецепт?'],
    'E-Rezept auf die Versichertenkarte': ['E-prescription on the insurance card', 'Sigorta kartına e-reçete', 'Е-рецепт на картку страхування', 'Э-рецепт на карту страхования'],
    'In der Praxis abholen': ['Collect at the practice', 'Muayenehaneden almak', 'Забрати у практиці', 'Забрать в праксисе'],
    'Überweisung – zu welcher Fachrichtung?': ['Referral – to which specialist?', 'Sevk – hangi uzmanlık alanına?', 'Направлення – до якого фахівця?', 'Направление – к какому специалисту?'],
    'Fachrichtung, z. B. Kardiologie': ['Specialty, e.g. cardiology (Kardiologie)', 'Uzmanlık, örn. kardiyoloji (Kardiologie)', 'Фах, напр. кардіологія (Kardiologie)', 'Специальность, напр. кардиология (Kardiologie)'],
    'Fachrichtung': ['Specialty', 'Uzmanlık alanı', 'Фах', 'Специальность'],
    'Grund (kurz, freiwillig)': ['Reason (brief, optional)', 'Neden (kısaca, isteğe bağlı)', 'Причина (коротко, за бажанням)', 'Причина (кратко, по желанию)'],
    'Grund': ['Reason', 'Neden', 'Причина', 'Причина'],
    'Überweisung entfernen': ['Remove referral', 'Sevki kaldır', 'Прибрати направлення', 'Убрать направление'],
    '+ weitere Überweisung': ['+ another referral', '+ başka sevk', '+ ще одне направлення', '+ ещё одно направление'],
    'Die Überweisung liegt dann zur Abholung in der Praxis bereit.': ['The referral will then be ready for you to collect at the practice.', 'Sevk belgesini daha sonra muayenehaneden alabilirsiniz.', 'Направлення потім можна буде забрати у практиці.', 'Направление затем можно будет забрать в праксисе.'],
    'Ihr Anliegen': ['Your request', 'Talebiniz', 'Ваш запит', 'Ваш запрос'],
    'Ihre Nachricht': ['Your message', 'Mesajınız', 'Ваше повідомлення', 'Ваше сообщение'],
    'Ich bin Patientin oder Patient der Praxis und willige ein, dass meine Angaben verschlüsselt an die Praxis übertragen und dort bearbeitet werden.': ['I am a patient of the practice and consent to my details being sent to the practice in encrypted form and processed there.', 'Bu muayenehanenin hastasıyım ve bilgilerimin şifreli olarak muayenehaneye iletilmesini ve orada işlenmesini kabul ediyorum.', 'Я пацієнт або пацієнтка практики й погоджуюся, щоб мої дані передали до практики в зашифрованому вигляді й там обробили.', 'Я пациент или пациентка праксиса и соглашаюсь, чтобы мои данные были переданы в праксис в зашифрованном виде и там обработаны.'],
    'Kein Notfallkontakt: Im Notfall 112, außerhalb der Sprechzeiten 116 117.': ['Not for emergencies: in an emergency call 112, outside opening hours 116 117.', 'Acil durumlar için değildir: acil durumda 112, muayene saatleri dışında 116 117.', 'Не для невідкладних випадків: у невідкладному стані 112, поза годинами прийому 116 117.', 'Не для экстренных случаев: в экстренном случае 112, вне часов приёма 116 117.'],
    'Wir melden uns in der Regel am nächsten Werktag.': ['We usually get back to you on the next working day.', 'Genellikle bir sonraki iş günü size döneriz.', 'Зазвичай ми відповідаємо наступного робочого дня.', 'Обычно мы отвечаем на следующий рабочий день.'],
    'Wir melden uns nach unserem Urlaub.': ['We will get back to you after our holiday.', 'Tatilimizden sonra size döneriz.', 'Ми відповімо після нашої відпустки.', 'Мы ответим после нашего отпуска.'],
    'Wir melden uns, sobald die Praxis wieder geöffnet ist.': ['We will get back to you as soon as the practice is open again.', 'Muayenehane yeniden açılınca size döneriz.', 'Ми відповімо, щойно практика знову відкриється.', 'Мы ответим, как только праксис снова откроется.'],
    'Dringend:': ['Urgent:', 'Acil:', 'Терміново:', 'Срочно:'],
    'Vertretung': ['stand-in practice', 'vekil muayenehane', 'практика на заміну', 'замещающий праксис'],
    'ärztlicher Bereitschaftsdienst': ['out-of-hours medical service', 'nöbetçi doktor hizmeti', 'черговий лікар', 'дежурный врач'],
    'Anfrage senden': ['Send request', 'Talebi gönder', 'Надіслати запит', 'Отправить запрос'],
    'verschlüsselt übertragen': ['sent encrypted', 'şifreli iletilir', 'передається зашифровано', 'передаётся в зашифрованном виде'],
    'Vielen Dank, Ihre Anfrage ist angekommen.': ['Thank you, we have received your request.', 'Teşekkürler, talebiniz bize ulaştı.', 'Дякуємо, ваш запит надійшов.', 'Спасибо, ваш запрос получен.'],
    'Ihre Vorgangsnummer:': ['Your reference number:', 'İşlem numaranız:', 'Номер вашого запиту:', 'Номер вашего запроса:'],
    'Wir melden uns, wenn sie bearbeitet ist.': ['We will get back to you once it has been processed.', 'İşlendiğinde size döneriz.', 'Ми повідомимо, коли його опрацюємо.', 'Мы сообщим, когда он будет обработан.'],
    '+ Weiteres Anliegen': ['+ Another request', '+ Başka bir talep', '+ Ще один запит', '+ Ещё один запрос'],
    '„Weiteres Anliegen“ behält Name, Geburtsdatum und Telefon – Sie füllen nur das neue Anliegen aus.': ['“Another request” keeps your name, date of birth and phone number – you only fill in the new request.', '“Başka bir talep” ad, doğum tarihi ve telefonu korur – yalnızca yeni talebi doldurursunuz.', '«Ще один запит» зберігає ім’я, дату народження й телефон – ви заповнюєте лише новий запит.', '«Ещё один запрос» сохраняет имя, дату рождения и телефон – вы заполняете только новый запрос.'],
    'Bitte oben mindestens ein Anliegen ankreuzen.': ['Please tick at least one request above.', 'Lütfen yukarıdan en az bir talep işaretleyin.', 'Позначте вгорі принаймні один запит.', 'Отметьте вверху хотя бы один запрос.'],
    'Bitte zuerst die Frage oben beantworten.': ['Please answer the question above first.', 'Lütfen önce yukarıdaki soruyu yanıtlayın.', 'Спершу дайте відповідь на запитання вгорі.', 'Сначала ответьте на вопрос вверху.'],
    'Wird verschlüsselt und gesendet …': ['Encrypting and sending …', 'Şifreleniyor ve gönderiliyor …', 'Шифруємо й надсилаємо …', 'Шифруем и отправляем …'],
    'Die Anfrage ließ sich nicht senden. Bitte erneut versuchen oder rufen Sie uns an.': ['The request could not be sent. Please try again or call us.', 'Talep gönderilemedi. Lütfen tekrar deneyin veya bizi arayın.', 'Не вдалося надіслати запит. Спробуйте ще раз або зателефонуйте нам.', 'Не удалось отправить запрос. Попробуйте ещё раз или позвоните нам.'],
    'Zurzeit sind keine Online-Anfragen möglich. Bitte rufen Sie uns an.': ['Online requests are not possible at the moment. Please call us.', 'Şu anda çevrimiçi talep mümkün değil. Lütfen bizi arayın.', 'Зараз онлайн-запити неможливі. Будь ласка, зателефонуйте нам.', 'Сейчас онлайн-запросы невозможны. Пожалуйста, позвоните нам.'],
    'Von diesem Anschluss kamen heute schon viele Anfragen. Bitte rufen Sie uns an.': ['Many requests have already come from this connection today. Please call us.', 'Bugün bu bağlantıdan çok sayıda talep geldi. Lütfen bizi arayın.', 'Із цього підключення сьогодні вже було багато запитів. Будь ласка, зателефонуйте нам.', 'С этого подключения сегодня уже было много запросов. Пожалуйста, позвоните нам.'],
    'Das Formular ist abgelaufen. Bitte die Seite neu laden.': ['The form has expired. Please reload the page.', 'Formun süresi doldu. Lütfen sayfayı yeniden yükleyin.', 'Час форми минув. Перезавантажте сторінку.', 'Время формы истекло. Перезагрузите страницу.'],
    'Bitte einen Moment warten und erneut senden.': ['Please wait a moment and send again.', 'Lütfen biraz bekleyip tekrar gönderin.', 'Зачекайте хвилинку й надішліть ще раз.', 'Подождите немного и отправьте ещё раз.'],
    'Die Online-Anfrage ist gerade nicht erreichbar.': ['The online request service is not available right now.', 'Çevrimiçi talep şu anda kullanılamıyor.', 'Онлайн-запит зараз недоступний.', 'Онлайн-запрос сейчас недоступен.'],
    'Haben Sie akute Beschwerden?': ['Do you have acute symptoms?', 'Akut şikâyetiniz mi var?', 'У вас гострі скарги?', 'У вас острые жалобы?'],
    'Dann rufen Sie uns bitte an. Eine Nachricht lesen wir vielleicht erst später.': ['Then please call us. We may not read a message until later.', 'O zaman lütfen bizi arayın. Mesajı daha geç okuyabiliriz.', 'Тоді зателефонуйте нам. Повідомлення ми, можливо, прочитаємо пізніше.', 'Тогда позвоните нам. Сообщение мы, возможно, прочитаем позже.'],
    'Akuttermin buchen': ['Book an urgent appointment', 'Acil randevu al', 'Записатися терміново', 'Записаться срочно'],
    'Nein, nur Nachricht': ['No, just a message', 'Hayır, yalnızca mesaj', 'Ні, лише повідомлення', 'Нет, только сообщение'],
    'Weiter zur Nachricht': ['Continue to the message', 'Mesaja devam et', 'Далі до повідомлення', 'Далее к сообщению'],
    'Schließen': ['Close', 'Kapat', 'Закрити', 'Закрыть']
  };
  /** Die Wortsuche versteht nur Deutsch; deshalb steht in jeder anderen Sprache dieser Satz dauerhaft unter der Notfallzeile. */
  var NOTFALL_MEHR = {en: 'Chest pain, trouble breathing, paralysis, heavy bleeding or very unwell? Call 112 now. If in doubt, call too.',
    tr: 'Göğüs ağrısı, nefes darlığı, felç, şiddetli kanama veya çok mu kötüsünüz? Hemen 112\'yi arayın. Emin değilseniz de arayın.',
    uk: 'Біль у грудях, важко дихати, параліч, сильна кровотеча або дуже погано? Негайно телефонуйте 112. Якщо сумніваєтеся, теж телефонуйте.',
    ru: 'Боль в груди, трудно дышать, паралич, сильное кровотечение или очень плохо? Немедленно звоните 112. Если сомневаетесь, тоже звоните.'};
  var ZEITWORTE = {en: {um: 'at', ab: 'from', heute: 'today', morgen: 'tomorrow'}, tr: {um: 'saat', ab: 'en erken', heute: 'bugün', morgen: 'yarın'}, uk: {um: 'о', ab: 'з', heute: 'сьогодні', morgen: 'завтра'}, ru: {um: 'в', ab: 'с', heute: 'сегодня', morgen: 'завтра'}};
  var SCHRITT = {en: 'Step $1 of 3', tr: 'Adım $1 / 3', uk: 'Крок $1 з 3', ru: 'Шаг $1 из 3'};
  var TAGE = {en: '$1 days', tr: '$1 gün', uk: 'Днів: $1', ru: 'Дней: $1'};
  var NAECHSTE = {en: 'This time has just been taken. The next free one is ', tr: 'Bu saat az önce alındı. Sıradaki boş saat: ', uk: 'Цей час щойно зайняли. Наступний вільний: ', ru: 'Это время только что заняли. Следующее свободное: '};
  var ANLIEGEN = {en: 'Send $1 requests', tr: '$1 talebi gönder', uk: 'Надіслати запити: $1', ru: 'Отправить запросы: $1'};
  var TERMIN_WANN = {en: 'Appointment ', tr: 'Randevu: ', uk: 'Запис: ', ru: 'Запись: '};
  var AKUT_WANN = {en: 'The next urgent appointment is ', tr: 'En yakın acil randevu: ', uk: 'Найближчий терміновий прийом: ', ru: 'Ближайший срочный приём: '};
  var RUFNUMMER = {en: ', phone', tr: ', telefon', uk: ', телефон', ru: ', телефон'};
  var MELDEN_AB = {en: 'We will get back to you from ', tr: 'Size şu tarihten itibaren döneriz: ', uk: 'Ми відповімо, починаючи з: ', ru: 'Мы ответим, начиная с: '};
  var ZU_VON_BIS = {en: ['We are on holiday from $1 to $2.', 'The practice is closed from $1 to $2.'], tr: ['$1 – $2 arasında tatildeyiz.', 'Muayenehane $1 – $2 arasında kapalı.'],
    uk: ['Ми у відпустці з $1 до $2.', 'Практика зачинена з $1 до $2.'], ru: ['Мы в отпуске с $1 до $2.', 'Праксис закрыт с $1 до $2.']};
  var NAMEN = {};
  /** Wochentage und Monate aus dem Browser: Wort → Wort. */
  function zeitNamen(sprache) {
    if (NAMEN[sprache]) return NAMEN[sprache];
    var o = {}, f = function (was, d) { return new Intl.DateTimeFormat(sprache, was).format(d); };
    for (var i = 0; i < 7; i++) { var d = new Date(2023, 0, 1 + i, 12); o[WOCHENTAGE[i]] = f({weekday: 'long'}, d); o[WOCHENTAGE[i].slice(0, 2)] = f({weekday: 'short'}, d); }
    for (var m = 0; m < 12; m++) { var t = f({day: 'numeric', month: 'long'}, new Date(2023, m, 15, 12)); o[MONATE[m]] = t.replace(/[0-9.,]+/g, '').trim(); }
    return NAMEN[sprache] = o;
  }
  /** Tag und Uhrzeit wie „Donnerstag, 14. Januar um 10:05 Uhr“; null = darin steht noch etwas anderes. */
  function zeitUebersetzt(text, sprache) {
    var n = zeitNamen(sprache), z = ZEITWORTE[sprache], fremd = false;
    var o = text.replace(/[\u00a0 ]Uhr/g, '').replace(/[A-Za-zÄÖÜäöüß]+/g, function (w) { var k = w.toLowerCase(), hat = Object.prototype.hasOwnProperty, x = hat.call(z, k) ? z[k] : hat.call(n, w) ? n[w] : ''; if (!x) fremd = true; return x && w !== k && hat.call(z, k) ? x.charAt(0).toUpperCase() + x.slice(1) : x || w; });
    return fremd || !/[A-Za-zÄÖÜäöüß]/.test(text) ? null : o.replace(/(^|[^.0-9])([0-9]+)\. (?=[^0-9])/g, '$1$2 ');
  }
  /** Ein Text in der gewählten Sprache; null = bleibt, wie er ist. */
  function uebersetzt(text, sprache) {
    var nr = SPRACHEN.map(function (s) { return s[0]; }).indexOf(sprache) - 1, kern = text.replace(/\u00a0/g, ' ').trim(), m, o = null;
    if (nr < 0 || kern === '') return null;
    if (Object.prototype.hasOwnProperty.call(UEBERSETZT, kern)) o = UEBERSETZT[kern][nr];
    else if ((m = kern.match(/^(?:Akuttermin, )?Schritt ([1-3]) von 3 · (.+)$/))) o = SCHRITT[sprache].replace('$1', m[1]) + ' · ' + (uebersetzt(m[2], sprache) || m[2]);
    else if ((m = kern.match(/^Diese Zeit ist gerade weg\. Die nächste freie ist (.+)\.$/))) o = NAECHSTE[sprache] + (zeitUebersetzt(m[1], sprache) || m[1]) + '.';
    else if ((m = kern.match(/^([0-9]+) Anliegen senden$/))) o = ANLIEGEN[sprache].replace('$1', m[1]);
    else if ((m = kern.match(/^Termin (.+)$/))) o = (m = zeitUebersetzt(m[1], sprache)) === null ? null : TERMIN_WANN[sprache] + m;
    else if ((m = kern.match(/^Der nächste Akuttermin ist (.+)\.$/))) o = AKUT_WANN[sprache] + (zeitUebersetzt(m[1], sprache) || m[1]) + '.';
    else if ((m = kern.match(/^(Wir sind|Die Praxis ist) vom ([0-9.]+) bis ([0-9.]+) (?:im Urlaub|geschlossen)\.$/))) o = ZU_VON_BIS[sprache][m[1] === 'Wir sind' ? 0 : 1].replace('$1', m[2]).replace('$2', m[3]);
    else if ((m = kern.match(/^Wir melden uns ab (.+)$/))) o = (m = zeitUebersetzt(m[1], sprache)) === null ? null : MELDEN_AB[sprache] + m;
    else if ((m = kern.match(/^(.+[.!?]) (Wir melden uns.+)$/))) { var vorn = uebersetzt(m[1], sprache), hinten = uebersetzt(m[2], sprache); o = vorn === null || hinten === null ? null : vorn + ' ' + hinten; }     // nie halb
    else if (kern === 'Dringend: Vertretung') o = uebersetzt('Dringend:', sprache) + ' ' + uebersetzt('Vertretung', sprache);
    else if ((m = kern.match(/^(.+), Telefon$/))) o = (uebersetzt(m[1], sprache) || m[1]) + RUFNUMMER[sprache];     // der Name der Praxis bleibt
    else if ((m = kern.match(/^\. (.+)$/))) o = (m = uebersetzt(m[1], sprache)) === null ? null : '. ' + m;     // steht hinter der Vorgangsnummer
    else if ((m = kern.match(/^([0-9]+) Tage$/))) o = TAGE[sprache].replace('$1', m[1]);
    else o = zeitUebersetzt(kern, sprache);
    return o === null ? null : text.match(/^\s*/)[0] + o + text.match(/\s*$/)[0];
  }
  var sprache = 'de', sprachKisten = [];
  /** Sprachwahl über ein Formular setzen und seine Anzeige übersetzen, auch was später dazukommt. Die Kopfzeile des Fensters wird nur übersetzt. */
  function spracheEinrichten(box) {
    if (box.phSprache || typeof MutationObserver === 'undefined' || typeof WeakMap === 'undefined' || typeof Intl === 'undefined') return;
    var texte = new WeakMap(), reihe = el('div', 'ph-sprachen'), mehr = el('p', 'ph-t-klein ph-sprach-notfall');
    reihe.setAttribute('role', 'group'); reihe.setAttribute('aria-label', 'Sprache / Language'); reihe.translate = false; mehr.translate = false;
    /** Merkt sich den deutschen Text; kam seitdem ein neuer, gilt der. */
    var eines = function (wo, feld, ist, setzen) {
      var m = texte.get(wo) || {}, x = m[feld];
      if (!x || x.neu !== ist) x = m[feld] = {de: ist, neu: ist};
      texte.set(wo, m);
      var soll = sprache === 'de' ? x.de : uebersetzt(x.de, sprache);
      if (soll === null) soll = x.de;
      x.neu = soll;
      if (soll !== ist) setzen(soll);
    };
    var gang = function (n) {
      if (n === reihe || n === mehr) return;
      if (n.nodeType === 3) { eines(n, 't', n.nodeValue, function (s) { n.nodeValue = s; }); return; }
      if (n.nodeType !== 1 || n.localName === 'svg' || n.localName === 'script') return;
      ['placeholder', 'aria-label'].forEach(function (a) { if (n.hasAttribute(a)) eines(n, a, n.getAttribute(a), function (s) { n.setAttribute(a, s); }); });
      Array.prototype.slice.call(n.childNodes).forEach(gang);
    };
    SPRACHEN.forEach(function (s) {
      var b = el('button', 'ph-sprache', s[1]);
      b.lang = s[0];
      b.addEventListener('click', function () { sprache = s[0]; try { sessionStorage.setItem('ph-sprache', sprache); } catch (e) { /* ohne Speicher gilt die Wahl für diese Seite */ } sprachKisten.forEach(function (f) { f(); }); });
      reihe.appendChild(b);
    });
    var stelle = box.querySelector('.ph-t-notfall');
    if (!box.classList.contains('ph-af-kopf')) box.insertBefore(reihe, box.firstChild);
    if (!stelle && box.querySelector('.ph-af-kacheln')) stelle = reihe;      // Übersicht: Auch „Sonstiges“ erkennt Notfallwörter nur auf Deutsch
    if (stelle) stelle.parentNode.insertBefore(mehr, stelle.nextSibling);
    var alles = function () {
      Array.prototype.forEach.call(reihe.children, function (b) { b.setAttribute('aria-pressed', b.lang === sprache ? 'true' : 'false'); });
      mehr.textContent = NOTFALL_MEHR[sprache] || ''; mehr.hidden = !stelle || sprache === 'de';
      box.lang = sprache;
      gang(box);
    };
    new MutationObserver(function (l) { l.forEach(function (m) { if (m.type === 'childList') Array.prototype.forEach.call(m.addedNodes, gang); else gang(m.target); }); })
      .observe(box, {subtree: true, childList: true, characterData: true, attributes: true, attributeFilter: ['placeholder', 'aria-label']});
    box.phSprache = true;
    sprachKisten.push(alles);
    alles();
  }
  /** Die Praxis bietet Sprachen an: an allen Terminformularen der Seite zeigen, ab 0.27.0 auch auf der Übersicht mit den Kacheln und im Formular der Online-Anfrage. */
  function sprachenZeigen() {
    if (!sprachKisten.length) {
      var gemerkt = '';
      try { gemerkt = sessionStorage.getItem('ph-sprache') || ''; } catch (e) { gemerkt = ''; }
      var browser = String(navigator.language || '').slice(0, 2).toLowerCase();
      sprache = SPRACHEN.some(function (s) { return s[0] === (gemerkt || browser); }) ? gemerkt || browser : 'de';
    }
    document.querySelectorAll('.ph-termin, .ph-da').forEach(spracheEinrichten);
    document.querySelectorAll('.ph-af-kacheln').forEach(function (k) { spracheEinrichten(k.closest('.ph-anfrage')); });
    document.querySelectorAll('.ph-af-kopf').forEach(spracheEinrichten);
  }

  /** Seite /?pa#<Code>: am Eingang anmelden. Die Antwort ist immer dieselbe; ob es einen Termin gibt, prüft erst der Praxisserver. */
  function daEinrichten(seite) {
    var form = seite.querySelector('form'), code = (location.hash.match(/^#([A-Za-z0-9_-]{22})(?![A-Za-z0-9_-])/) || ['', ''])[1], route = seite.getAttribute('data-route') || '';
    var status = seite.querySelector('.ph-t-fehlt'), knopf = form && form.querySelector('.ph-t-haupt');
    if (!form || !knopf || !krypto || !krypto.subtle || typeof Intl === 'undefined') return;
    window.addEventListener('hashchange', function () { location.reload(); });
    if (!code) { status.textContent = 'Bitte scannen Sie den Aushang in der Praxis.'; holen(route + '/termin/frei').then(function (j) { if (j && j.sprachen === true) sprachenZeigen(); }).catch(function () {}); return; }
    var vorrat = ticketVorrat(route), frei = holen(route + '/termin/frei'), nr = kennung();
    vorrat.holen().catch(function () {});
    frei.then(function (j) { if (j && j.sprachen === true) sprachenZeigen(); }).catch(function () {});
    form.querySelector('fieldset').disabled = false;
    [['tag', 'monat'], ['monat', 'jahr']].forEach(function (x) { form.elements[x[0]].addEventListener('input', function () { if (/^[0-9]{2}$/.test(this.value)) form.elements[x[1]].focus(); }); });
    form.addEventListener('submit', async function (e) {
      e.preventDefault();
      var w = function (n) { return form.elements[n].value.trim(); }, heute = teileZeit(Date.now() / 1000).tag, name = w('nachname').slice(0, 60), geb = geburtstag(w('tag'), w('monat'), w('jahr'), heute);
      status.textContent = !name ? 'Bitte den Nachnamen eintragen.' : !geb ? 'Bitte Tag, Monat und Jahr eintragen, zum Beispiel 01 04 1970.' : '';
      if (!name || !geb) { form.elements[name ? 'tag' : 'nachname'].focus(); return; }
      knopf.disabled = true;
      knopf.textContent = 'Wird gesendet …';
      var g = 'zu';
      try {
        var j = await frei.catch(function () { return holen(route + '/termin/frei'); });
        g = await terminSenden(route, vorrat, j.schluessel, {art: 'da', buchung: nr, code: code, nachname: name, geburtsdatum: geb}, '', w('webseite'));
      } catch (x) { g = 'zu'; }
      if (g === 'ok') {
        if (window.history && history.replaceState) history.replaceState(null, '', location.pathname + location.search);
        form.reset();
        form.hidden = true;
        seite.querySelector('.ph-da-fertig').hidden = false;
        seite.querySelector('.ph-da-fertig').focus();
        return;
      }
      status.textContent = 'Das hat nicht geklappt. Bitte kommen Sie zum Empfang.';
      knopf.disabled = false;
      knopf.textContent = 'Ich bin da';
    });
  }


  function start() {
    document.querySelectorAll('.ph-anfrage').forEach(einrichten);
    document.querySelectorAll('.ph-bewerbung').forEach(bewerbungEinrichten);
    document.querySelectorAll('.ph-termin:not(.ph-arten)').forEach(terminEinrichten);
    document.querySelectorAll('.ph-arten').forEach(artEinrichten);
    document.querySelectorAll('.ph-absage:not(.ph-buchlink):not(.ph-da)').forEach(linkEinrichten);
    document.querySelectorAll('.ph-da').forEach(daEinrichten);
    document.querySelectorAll('.ph-buchlink').forEach(terminlinkEinrichten);
    var knopf = document.querySelector('.ph-af-knopf');
    var fenster = document.querySelector('.ph-af-fenster'), oeffnen = null;
    // Steht das Formular schon auf der Seite (Kurzcode), braucht es den schwebenden Knopf nicht: Er läge auf der Taste „Weiter“.
    if (knopf && Array.prototype.some.call(document.querySelectorAll('.ph-termin'), function (t) { return !t.closest('dialog'); })) {
      knopf.hidden = true;
    } else if (knopf && fenster && typeof fenster.showModal === 'function') {
      oeffnen = function () { fenster.showModal(); var i = fenster.querySelector('.ph-af-kacheln a, .ph-af-kacheln input, .ph-t-kachel, .ph-a-kachel, .ph-n-kachel'); if (i) i.focus(); fenster.querySelectorAll('.ph-termin').forEach(function (t) { if (t.phOeffnen) t.phOeffnen(); }); };
      knopf.addEventListener('click', oeffnen);
      fenster.querySelector('.ph-af-zu').addEventListener('click', function () { fenster.close(); });
      // Klick daneben schließt nur ein Fenster, in dem noch nichts eingetragen ist
      fenster.addEventListener('click', function (e) {
        if (e.target !== fenster) return;
        var r = fenster.getBoundingClientRect();
        if (e.clientX >= r.left && e.clientX <= r.right && e.clientY >= r.top && e.clientY <= r.bottom) return;
        if (!Array.prototype.some.call(fenster.querySelectorAll('input, textarea'), function (i) { return i.type === 'checkbox' || i.type === 'radio' ? i.checked !== i.defaultChecked : i.value !== i.defaultValue; })) fenster.close();
      });
    } else if (knopf) {
      knopf.hidden = true;
    }
    direktlink(fenster, oeffnen);
  }

  if (typeof module === 'object' && module.exports) module.exports = {auWahl: auWahl, tageZahl: tageZahl, AU: [AU_VOR, AU_TAGE], quartalAb: quartalAb, besuchAb: besuchAb, besuchHindernis: besuchHindernis, besuchFragen: besuchFragen, uebersetzt: uebersetzt, UEBERSETZT: UEBERSETZT, linkWert: linkWert, artZu: artZu, filterNeu: filterNeu, zeitenGefiltert: zeitenGefiltert, amNaechsten: amNaechsten, dreiVorschlaege: dreiVorschlaege, filterTage: filterTage, monatPlus: monatPlus, linkLesen: linkLesen, linkListe: linkListe, darfVerschieben: darfVerschieben, mussWarnen: mussWarnen, darfNeuWaehlen: darfNeuWaehlen, regelZu: regelZu, zeitenZu: zeitenZu, satzZeit: satzZeit, kalenderDatei: kalenderDatei, wortsuche: wortsuche, handyNummer: handyNummer, geburtstag: geburtstag, wannText: wannText, terminSenden: terminSenden, ticketVorrat: ticketVorrat, ANLASS_SYMBOLE: ANLASS_SYMBOLE, TERMIN_INFO: TERMIN_INFO, TERMIN_INFO2: TERMIN_INFO2, TERMIN_STUFE: TERMIN_STUFE, urlaub: urlaub, antwortSatz: antwortSatz, hatLink: hatLink, LINK: LINK, ADRESSE: ADRESSE, GETRENNT: GETRENNT, bewerbungVerschluesseln: bewerbungVerschluesseln, verschluesseln: verschluesseln, auffuellen: auffuellen, STUFEN: STUFEN, rechnen: rechnen, nullBits: nullBits, datenAus: datenAus, textAus: textAus};
  if (typeof document !== 'undefined') {
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start); else start();
  }
})();
