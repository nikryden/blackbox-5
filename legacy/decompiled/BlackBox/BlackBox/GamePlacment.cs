using System;
using System.Collections.Generic;
using System.Diagnostics;
using System.Linq;
using System.Runtime.CompilerServices;
using System.Windows;
using System.Windows.Controls;
using System.Windows.Media.Imaging;
using Microsoft.VisualBasic.CompilerServices;

namespace BlackBox;

public class GamePlacment
{
	private enum SearchDirection
	{
		Left,
		Down,
		Upp,
		Right
	}

	private class ReturnValue
	{
		public RetunTypes ReturnType;

		public int ReturnNumber;

		public ReturnValue()
		{
			ReturnType = RetunTypes.None;
			ReturnNumber = 0;
		}
	}

	private enum RetunTypes
	{
		Hit,
		Reflection,
		Deflection,
		None
	}

	[CompilerGenerated]
	internal class _Closure_0024__12
	{
		public KeyValuePair<Image, BallInfo> _0024VB_0024Local_cB;

		[DebuggerNonUserCode]
		public _Closure_0024__12(_Closure_0024__12 other)
		{
			if (other != null)
			{
				_0024VB_0024Local_cB = other._0024VB_0024Local_cB;
			}
		}

		[DebuggerNonUserCode]
		public _Closure_0024__12()
		{
		}
	}

	[CompilerGenerated]
	internal class _Closure_0024__13
	{
		public KeyValuePair<Image, BallInfo> _0024VB_0024Local_cB;

		[DebuggerNonUserCode]
		public _Closure_0024__13(_Closure_0024__13 other)
		{
			if (other != null)
			{
				_0024VB_0024Local_cB = other._0024VB_0024Local_cB;
			}
		}

		[DebuggerNonUserCode]
		public _Closure_0024__13()
		{
		}
	}

	private string gDbFile;

	private Dictionary<Image, BallInfo> _imageDir;

	private Dictionary<Image, BallInfo> _imgPlasedBall;

	private Grid _PlayGrid;

	public Dictionary<Image, BallInfo> AtomTofind
	{
		get
		{
			return _imageDir;
		}
		set
		{
			_imageDir = value;
		}
	}

	public Dictionary<Image, BallInfo> AtomPlace
	{
		get
		{
			return _imgPlasedBall;
		}
		set
		{
			_imgPlasedBall = value;
		}
	}

	public string GameId
	{
		get
		{
			var enumerable = from i in _imageDir
				orderby i.Value.Y, i.Value.X
				select new
				{
					i.Value.X,
					i.Value.Y
				};
			string text = "";
			foreach (var item in enumerable)
			{
				text = text + Conversions.ToString(item.X) + Conversions.ToString(item.Y);
			}
			return CryptItNow.Encrypt(text).TrimEnd('=');
		}
		set
		{
			_imageDir.Clear();
			string text = CryptItNow.Decrypt(value + "==");
			char[] array = text.ToCharArray();
			int num = array.Count();
			int num2 = 0;
			checked
			{
				while (true)
				{
					int num3 = num2;
					int num4 = num;
					if (num3 <= num4)
					{
						int num5 = array[num2];
						int num6 = array[num2 + 1];
						Image image = new Image();
						image.Name = "Ball" + Conversions.ToString(num2);
						image.VerticalAlignment = VerticalAlignment.Center;
						image.Width = 60.0;
						image.Height = 60.0;
						image.Source = new BitmapImage(new Uri("pack://application:,,,/Images/Ball2.png"));
						_PlayGrid.Children.Add(image);
						Grid.SetColumn(image, num5);
						Grid.SetRow(image, num6);
						BallInfo ballInfo = new BallInfo();
						ballInfo.X = num5;
						ballInfo.Y = num6;
						_imageDir.Add(image, ballInfo);
						num2 += 2;
						continue;
					}
					break;
				}
			}
		}
	}

	public GamePlacment(Grid PlayGrid)
	{
		gDbFile = Environment.GetFolderPath(Environment.SpecialFolder.Desktop) + "\\example.db3";
		_imageDir = new Dictionary<Image, BallInfo>();
		_imgPlasedBall = new Dictionary<Image, BallInfo>();
		_PlayGrid = PlayGrid;
	}

	public void SaveData()
	{
	}

	public void PlaceAtomToFind(int X, int Y)
	{
		IEnumerable<KeyValuePair<Image, BallInfo>> enumerable = from i in _imageDir
			where (i.Value.X == X) & (i.Value.Y == Y)
			select (i);
		if (enumerable.Count() == 0)
		{
			Image image = new Image();
			image.Name = "Ball";
			image.VerticalAlignment = VerticalAlignment.Center;
			image.Width = 60.0;
			image.Height = 60.0;
			image.Source = new BitmapImage(new Uri("pack://application:,,,/Images/Ball2.png"));
			_PlayGrid.Children.Add(image);
			Grid.SetColumn(image, X);
			Grid.SetRow(image, Y);
			BallInfo ballInfo = new BallInfo();
			ballInfo.X = X;
			ballInfo.Y = Y;
			_imageDir.Add(image, ballInfo);
		}
		else
		{
			_imageDir.Remove((Image)enumerable);
		}
	}

	public void PlaceAtomPlace(int X, int Y)
	{
		IEnumerable<KeyValuePair<Image, BallInfo>> enumerable = from i in _imgPlasedBall
			where (i.Value.X == X) & (i.Value.Y == Y)
			select (i);
		if (enumerable.Count() == 0)
		{
			Image image = new Image();
			image.Name = "Ball";
			image.VerticalAlignment = VerticalAlignment.Center;
			image.Width = 60.0;
			image.Height = 60.0;
			image.Source = new BitmapImage(new Uri("pack://application:,,,/Images/Ball2.png"));
			_PlayGrid.Children.Add(image);
			Grid.SetColumn(image, X);
			Grid.SetRow(image, Y);
			BallInfo ballInfo = new BallInfo();
			ballInfo.X = X;
			ballInfo.Y = Y;
			_imageDir.Add(image, ballInfo);
		}
		else
		{
			_imageDir.Remove((Image)enumerable);
		}
	}

	private ReturnValue SearchBall(int x, int y, SearchDirection Direction)
	{
		int returnNumber = 0;
		checked
		{
			switch (unchecked((int)Direction))
			{
			case 0:
			{
				returnNumber = 25 - y;
				int num16 = 0;
				int num17 = 0;
				int num18 = 0;
				int num19 = 0;
				int num20 = 0;
				IOrderedEnumerable<KeyValuePair<Image, BallInfo>> source10 = from i in _imageDir
					where (i.Value.Y == y - 1) & (i.Value.X > x)
					orderby i.Value.X
					select i;
				if (source10.Count() > 0)
				{
					num16 = source10.First().Value.X;
					num17 = source10.First().Value.Y;
				}
				IOrderedEnumerable<KeyValuePair<Image, BallInfo>> source11 = from i in _imageDir
					where (i.Value.Y == y + 1) & (i.Value.X > x)
					orderby i.Value.X
					select i;
				if (source11.Count() > 0)
				{
					num18 = source11.First().Value.X;
					num19 = source11.First().Value.Y;
				}
				IEnumerable<KeyValuePair<Image, BallInfo>> source12 = _imageDir.Where([SpecialName] (KeyValuePair<Image, BallInfo> i) => (i.Value.Y == y) & (i.Value.X >= x) & ((((i.Value.X <= num16) | (num16 == 0)) & ((i.Value.X <= num18) | (num18 == 0))) | ((num16 == 0) & (num18 == 0))));
				if (source12.Count() > 0)
				{
					num20 = source12.First().Value.X;
				}
				if (num20 > 0)
				{
					ReturnValue returnValue10 = new ReturnValue();
					returnValue10.ReturnType = RetunTypes.Hit;
					return returnValue10;
				}
				if ((num16 == 1) | (num18 == 1))
				{
					ReturnValue returnValue11 = new ReturnValue();
					returnValue11.ReturnType = RetunTypes.Reflection;
					return returnValue11;
				}
				if ((num16 > 0 && num18 > 0 && num16 > num20 && num18 == num16) ? true : false)
				{
					ReturnValue returnValue12 = new ReturnValue();
					returnValue12.ReturnType = RetunTypes.Reflection;
					return returnValue12;
				}
				if (num16 > 0 && (((num18 != 0 && num16 < num18) || num18 == 0) ? true : false))
				{
					return SearchBall(num16 - 1, y, SearchDirection.Down);
				}
				if (num18 > 0 && (((num16 != 0 && num18 < num16) || num16 == 0) ? true : false))
				{
					return SearchBall(num18 - 1, y, SearchDirection.Upp);
				}
				if (num20 > 0)
				{
					ReturnValue returnValue13 = new ReturnValue();
					returnValue13.ReturnType = RetunTypes.Hit;
					return returnValue13;
				}
				break;
			}
			case 3:
			{
				returnNumber = y;
				int num11 = 9;
				int num12 = 0;
				int num13 = 9;
				int num14 = 0;
				int num15 = 9;
				IOrderedEnumerable<KeyValuePair<Image, BallInfo>> source7 = from i in _imageDir
					where (i.Value.Y == y - 1) & (i.Value.X < x)
					orderby i.Value.X
					select i;
				if (source7.Count() > 0)
				{
					num11 = source7.Last().Value.X;
					num12 = source7.Last().Value.Y;
				}
				IOrderedEnumerable<KeyValuePair<Image, BallInfo>> source8 = from i in _imageDir
					where (i.Value.Y == y + 1) & (i.Value.X < x)
					orderby i.Value.X
					select i;
				if (source8.Count() > 0)
				{
					num13 = source8.Last().Value.X;
					num14 = source8.Last().Value.Y;
				}
				IEnumerable<KeyValuePair<Image, BallInfo>> source9 = _imageDir.Where([SpecialName] (KeyValuePair<Image, BallInfo> i) => (i.Value.Y == y) & (i.Value.X <= x) & ((((i.Value.X >= num11) | (num11 == 9)) & ((i.Value.X >= num13) | (num13 == 9))) | ((num11 == 9) & (num13 == 9))));
				if (source9.Count() > 0)
				{
					num15 = source9.Last().Value.X;
				}
				if (num15 < 9)
				{
					ReturnValue returnValue7 = new ReturnValue();
					returnValue7.ReturnType = RetunTypes.Hit;
					return returnValue7;
				}
				if ((num11 == 8) | (num13 == 8))
				{
					ReturnValue returnValue8 = new ReturnValue();
					returnValue8.ReturnType = RetunTypes.Reflection;
					return returnValue8;
				}
				if ((num11 < 9 && num13 < 9 && num11 < num15 && num13 == num11) ? true : false)
				{
					ReturnValue returnValue9 = new ReturnValue();
					returnValue9.ReturnType = RetunTypes.Reflection;
					return returnValue9;
				}
				if (num11 < 9 && (((num13 != 9 && num11 > num13) || num13 == 9) ? true : false))
				{
					return SearchBall(num11 + 1, y, SearchDirection.Down);
				}
				if (num13 < 9 && (((num11 != 9 && num13 > num11) || num11 == 9) ? true : false))
				{
					return SearchBall(num13 + 1, y, SearchDirection.Upp);
				}
				break;
			}
			case 2:
			{
				returnNumber = 33 - x;
				int num6 = 0;
				int num7 = 9;
				int num8 = 0;
				int num9 = 9;
				int num10 = 9;
				IOrderedEnumerable<KeyValuePair<Image, BallInfo>> source4 = from i in _imageDir
					where (i.Value.X == x - 1) & (i.Value.Y < y)
					orderby i.Value.Y
					select i;
				if (source4.Count() > 0)
				{
					num6 = source4.Last().Value.X;
					num7 = source4.Last().Value.Y;
				}
				IOrderedEnumerable<KeyValuePair<Image, BallInfo>> source5 = from i in _imageDir
					where (i.Value.X == x + 1) & (i.Value.Y < y)
					orderby i.Value.Y
					select i;
				if (source5.Count() > 0)
				{
					num8 = source5.Last().Value.X;
					num9 = source5.Last().Value.Y;
				}
				IEnumerable<KeyValuePair<Image, BallInfo>> source6 = _imageDir.Where([SpecialName] (KeyValuePair<Image, BallInfo> i) => (i.Value.X == x) & (i.Value.Y <= y) & ((((i.Value.Y >= num7) | (num7 == 9)) & ((i.Value.Y >= num9) | (num9 == 9))) | ((num7 == 9) & (num9 == 9))));
				if (source6.Count() > 0)
				{
					num10 = source6.Last().Value.Y;
				}
				if (num10 < 9)
				{
					ReturnValue returnValue4 = new ReturnValue();
					returnValue4.ReturnType = RetunTypes.Hit;
					return returnValue4;
				}
				if ((num7 == 8) | (num9 == 8))
				{
					ReturnValue returnValue5 = new ReturnValue();
					returnValue5.ReturnType = RetunTypes.Reflection;
					return returnValue5;
				}
				if ((num7 < 9 && num9 < 9 && num7 < num10 && num9 == num7) ? true : false)
				{
					ReturnValue returnValue6 = new ReturnValue();
					returnValue6.ReturnType = RetunTypes.Reflection;
					return returnValue6;
				}
				if (num7 < 9 && (((num9 != 0 && num7 > num9) || num9 == 9) ? true : false))
				{
					return SearchBall(x, num7 + 1, SearchDirection.Left);
				}
				if (num9 < 9 && (((num7 != 0 && num9 > num7) || num7 == 9) ? true : false))
				{
					return SearchBall(x, num9 + 1, SearchDirection.Right);
				}
				break;
			}
			case 1:
			{
				returnNumber = x + 8;
				int num = 0;
				int num2 = 0;
				int num3 = 0;
				int num4 = 0;
				int num5 = 0;
				IOrderedEnumerable<KeyValuePair<Image, BallInfo>> source = from i in _imageDir
					where (i.Value.X == x - 1) & (i.Value.Y >= y)
					orderby i.Value.Y
					select i;
				if (source.Count() > 0)
				{
					num = source.First().Value.X;
					num2 = source.First().Value.Y;
				}
				IOrderedEnumerable<KeyValuePair<Image, BallInfo>> source2 = from i in _imageDir
					where (i.Value.X == x + 1) & (i.Value.Y >= y)
					orderby i.Value.Y
					select i;
				if (source2.Count() > 0)
				{
					num3 = source2.First().Value.X;
					num4 = source2.First().Value.Y;
				}
				IEnumerable<KeyValuePair<Image, BallInfo>> source3 = _imageDir.Where([SpecialName] (KeyValuePair<Image, BallInfo> i) => (i.Value.X == x) & (i.Value.Y >= y) & ((((i.Value.Y <= num2) | (num2 == 0)) & ((i.Value.Y <= num4) | (num4 == 0))) | ((num2 == 0) & (num4 == 0))));
				if (source3.Count() > 0)
				{
					num5 = source3.First().Value.Y;
				}
				if (num5 > 0)
				{
					ReturnValue returnValue = new ReturnValue();
					returnValue.ReturnType = RetunTypes.Hit;
					return returnValue;
				}
				if ((num2 == 1) | (num4 == 1))
				{
					ReturnValue returnValue2 = new ReturnValue();
					returnValue2.ReturnType = RetunTypes.Reflection;
					return returnValue2;
				}
				if ((num2 > 0 && num4 > 0 && num2 > num5 && num4 == num2) ? true : false)
				{
					ReturnValue returnValue3 = new ReturnValue();
					returnValue3.ReturnType = RetunTypes.Reflection;
					return returnValue3;
				}
				if (num2 > 0 && (((num4 != 0 && num2 < num4) || num4 == 0) ? true : false))
				{
					return SearchBall(x, num2 - 1, SearchDirection.Left);
				}
				if (num4 > 0 && (((num2 != 0 && num4 < num2) || num2 == 0) ? true : false))
				{
					return SearchBall(x, num4 - 1, SearchDirection.Right);
				}
				break;
			}
			}
			ReturnValue returnValue14 = new ReturnValue();
			returnValue14.ReturnType = RetunTypes.Deflection;
			returnValue14.ReturnNumber = returnNumber;
			return returnValue14;
		}
	}

	private object FoundAll()
	{
		int num = 0;
		_Closure_0024__12 obj = default;
		foreach (KeyValuePair<Image, BallInfo> item in _imgPlasedBall)
		{
			obj = new _Closure_0024__12(obj);
			obj._0024VB_0024Local_cB = item;
			if (_imageDir.Where(obj._Lambda_0024__32).Count() > 0)
			{
				num = checked(num + 1);
			}
		}
		return num == _imageDir.Count;
	}

	private int NumberAtomsToFind()
	{
		int num = 0;
		checked
		{
			_Closure_0024__13 obj = default;
			foreach (KeyValuePair<Image, BallInfo> item in _imgPlasedBall)
			{
				obj = new _Closure_0024__13(obj);
				obj._0024VB_0024Local_cB = item;
				if (_imageDir.Where(obj._Lambda_0024__33).Count() > 0)
				{
					num++;
				}
			}
			return _imageDir.Count - num;
		}
	}
}
