const bcrypt = require('bcryptjs');
const readline = require('node:readline/promises');
const { stdin: input, stdout: output } = require('node:process');
(async()=>{const rl=readline.createInterface({input,output});const p=await rl.question('Nueva contraseña de administrador (mínimo 14 caracteres): ');rl.close();if(p.length<14){console.error('Debe tener al menos 14 caracteres.');process.exit(1);}console.log('\nADMIN_PASSWORD_HASH='+await bcrypt.hash(p,12));})();