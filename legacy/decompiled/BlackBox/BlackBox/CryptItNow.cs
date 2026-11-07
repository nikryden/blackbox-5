using System;
using System.IO;
using System.Security.Cryptography;
using System.Text;
using Microsoft.VisualBasic.CompilerServices;

namespace BlackBox;

[StandardModule]
internal sealed class CryptItNow
{
	private static string _passPhrase = "Timeonline123";

	private static string _saltValue = "BlackBox2012!";

	public static string Encrypt(string plainText)
	{
		string text = "SHA1";
		int num = 2;
		string s = "@1B2c3D4e5F6g7H8";
		int num2 = 256;
		byte[] bytes = Encoding.ASCII.GetBytes(s);
		byte[] bytes2 = Encoding.ASCII.GetBytes(_saltValue);
		byte[] bytes3 = Encoding.UTF8.GetBytes(plainText);
		Rfc2898DeriveBytes rfc2898DeriveBytes = new Rfc2898DeriveBytes(_passPhrase, bytes2);
		byte[] bytes4 = rfc2898DeriveBytes.GetBytes(num2 / 8);
		RijndaelManaged rijndaelManaged = new RijndaelManaged();
		rijndaelManaged.Mode = CipherMode.CBC;
		ICryptoTransform transform = rijndaelManaged.CreateEncryptor(bytes4, bytes);
		MemoryStream memoryStream = new MemoryStream();
		CryptoStream cryptoStream = new CryptoStream(memoryStream, transform, CryptoStreamMode.Write);
		cryptoStream.Write(bytes3, 0, bytes3.Length);
		cryptoStream.FlushFinalBlock();
		byte[] inArray = memoryStream.ToArray();
		memoryStream.Close();
		cryptoStream.Close();
		return Convert.ToBase64String(inArray);
	}

	public static string Decrypt(string cipherText)
	{
		if (Operators.CompareString(cipherText, string.Empty, TextCompare: false) == 0)
		{
			return "";
		}
		int num = 2;
		string s = "@1B2c3D4e5F6g7H8";
		int num2 = 256;
		byte[] bytes = Encoding.ASCII.GetBytes(s);
		byte[] bytes2 = Encoding.ASCII.GetBytes(_saltValue);
		byte[] array = Convert.FromBase64String(cipherText);
		Rfc2898DeriveBytes rfc2898DeriveBytes = new Rfc2898DeriveBytes(_passPhrase, bytes2);
		byte[] bytes3 = rfc2898DeriveBytes.GetBytes(num2 / 8);
		RijndaelManaged rijndaelManaged = new RijndaelManaged();
		rijndaelManaged.Mode = CipherMode.CBC;
		ICryptoTransform transform = rijndaelManaged.CreateDecryptor(bytes3, bytes);
		MemoryStream memoryStream = new MemoryStream(array, writable: false);
		CryptoStream cryptoStream = new CryptoStream(memoryStream, transform, CryptoStreamMode.Read);
		byte[] array2 = new byte[checked(array.Length - 1 + 1)];
		int count = cryptoStream.Read(array2, 0, array2.Length);
		memoryStream.Close();
		cryptoStream.Close();
		return Encoding.UTF8.GetString(array2, 0, count);
	}
}
