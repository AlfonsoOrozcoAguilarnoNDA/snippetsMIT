import bcrypt

cadena = "Tu cadena"
hash_bytes = bcrypt.hashpw(cadena.encode("utf-8"), bcrypt.gensalt(rounds=12))
hash_str = hash_bytes.decode("utf-8")

print(f"El hash de tu cadena es {hash_str}")
