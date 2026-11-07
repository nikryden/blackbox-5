#define DEBUG
using System;
using System.Collections.Generic;
using System.ComponentModel;
using System.Diagnostics;
using System.Linq;
using System.Runtime.CompilerServices;
using System.Windows;
using System.Windows.Controls;
using System.Windows.Input;
using System.Windows.Markup;
using System.Windows.Media;
using System.Windows.Media.Imaging;
using BlackBox.Timeonline;
using Microsoft.VisualBasic;
using Microsoft.VisualBasic.CompilerServices;

namespace BlackBox;

[DesignerGenerated]
public partial class MainWindow : Window, IComponentConnector
{
	private enum ToDoType
	{
		Nothing,
		SetupGame,
		PlayingGame
	}

	private enum SearchDirection
	{
		Left,
		Down,
		Upp,
		Right
	}

	private enum RetunTypes
	{
		Hit,
		Reflection,
		Deflection,
		None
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

	[CompilerGenerated]
	internal class _Closure_0024__20
	{
		public KeyValuePair<Image, BallInfo> _0024VB_0024Local_cB;

		[DebuggerNonUserCode]
		public _Closure_0024__20(_Closure_0024__20 other)
		{
			if (other != null)
			{
				_0024VB_0024Local_cB = other._0024VB_0024Local_cB;
			}
		}

		[DebuggerNonUserCode]
		public _Closure_0024__20()
		{
		}
	}

	[CompilerGenerated]
	internal class _Closure_0024__22
	{
		public int _0024VB_0024Local_col;

		public int _0024VB_0024Local_row;

		[DebuggerNonUserCode]
		public _Closure_0024__22(_Closure_0024__22 other)
		{
			if (other != null)
			{
				_0024VB_0024Local_row = other._0024VB_0024Local_row;
				_0024VB_0024Local_col = other._0024VB_0024Local_col;
			}
		}

		[DebuggerNonUserCode]
		public _Closure_0024__22()
		{
		}
	}

	private static List<WeakReference> __ENCList = new List<WeakReference>();

	private Dictionary<Image, BallInfo> _imageDir;

	private Dictionary<Image, BallInfo> _imgPlasedBall;

	private ToDoType _ToDoType;

	private int _CountDeflections;

	private int _points;

	private DateTime _startTime;

	private Score _HGame;

	private GameList _ListOfGame;

	[AccessedThroughProperty("btnMinimize")]
	private Button _btnMinimize;

	[AccessedThroughProperty("Image3")]
	private Image _Image3;

	[AccessedThroughProperty("btnClose")]
	private Button _btnClose;

	[AccessedThroughProperty("Image1")]
	private Image _Image1;

	[AccessedThroughProperty("btnMNormalize")]
	private Button _btnMNormalize;

	[AccessedThroughProperty("ImgNorm")]
	private Image _ImgNorm;

	[AccessedThroughProperty("lblStatus")]
	private TextBlock _lblStatus;

	[AccessedThroughProperty("lblPoints")]
	private TextBlock _lblPoints;

	[AccessedThroughProperty("lblAtoms")]
	private TextBlock _lblAtoms;

	[AccessedThroughProperty("btnCheck")]
	private Button _btnCheck;

	[AccessedThroughProperty("btnEndCreate")]
	private Button _btnEndCreate;

	[AccessedThroughProperty("btnEndGame")]
	private Button _btnEndGame;

	[AccessedThroughProperty("grdPlayField")]
	private Grid _grdPlayField;

	[AccessedThroughProperty("MenyHolder")]
	private Viewbox _MenyHolder;

	[AccessedThroughProperty("btnResume")]
	private Button _btnResume;

	[AccessedThroughProperty("btnRandomeGame")]
	private Button _btnRandomeGame;

	[AccessedThroughProperty("cbxNumberOfBalls")]
	private ComboBox _cbxNumberOfBalls;

	[AccessedThroughProperty("btnCreateGame")]
	private Button _btnCreateGame;

	[AccessedThroughProperty("btnGamerscore")]
	private Button _btnGamerscore;

	[AccessedThroughProperty("btnStartTheGame")]
	private Button _btnStartTheGame;

	[AccessedThroughProperty("btnExit")]
	private Button _btnExit;

	internal virtual Button btnMinimize
	{
		[DebuggerNonUserCode]
		get
		{
			return _btnMinimize;
		}
		[MethodImpl(MethodImplOptions.Synchronized)]
		[DebuggerNonUserCode]
		set
		{
			RoutedEventHandler value2 = btnMinimize_Click;
			if (_btnMinimize != null)
			{
				_btnMinimize.Click -= value2;
			}
			_btnMinimize = value;
			if (_btnMinimize != null)
			{
				_btnMinimize.Click += value2;
			}
		}
	}

	internal virtual Image Image3
	{
		[DebuggerNonUserCode]
		get
		{
			return _Image3;
		}
		[MethodImpl(MethodImplOptions.Synchronized)]
		[DebuggerNonUserCode]
		set
		{
			_Image3 = value;
		}
	}

	internal virtual Button btnClose
	{
		[DebuggerNonUserCode]
		get
		{
			return _btnClose;
		}
		[MethodImpl(MethodImplOptions.Synchronized)]
		[DebuggerNonUserCode]
		set
		{
			RoutedEventHandler value2 = btnExit_Click;
			if (_btnClose != null)
			{
				_btnClose.Click -= value2;
			}
			_btnClose = value;
			if (_btnClose != null)
			{
				_btnClose.Click += value2;
			}
		}
	}

	internal virtual Image Image1
	{
		[DebuggerNonUserCode]
		get
		{
			return _Image1;
		}
		[MethodImpl(MethodImplOptions.Synchronized)]
		[DebuggerNonUserCode]
		set
		{
			_Image1 = value;
		}
	}

	internal virtual Button btnMNormalize
	{
		[DebuggerNonUserCode]
		get
		{
			return _btnMNormalize;
		}
		[MethodImpl(MethodImplOptions.Synchronized)]
		[DebuggerNonUserCode]
		set
		{
			RoutedEventHandler value2 = btnMNormalize_Click;
			if (_btnMNormalize != null)
			{
				_btnMNormalize.Click -= value2;
			}
			_btnMNormalize = value;
			if (_btnMNormalize != null)
			{
				_btnMNormalize.Click += value2;
			}
		}
	}

	internal virtual Image ImgNorm
	{
		[DebuggerNonUserCode]
		get
		{
			return _ImgNorm;
		}
		[MethodImpl(MethodImplOptions.Synchronized)]
		[DebuggerNonUserCode]
		set
		{
			_ImgNorm = value;
		}
	}

	internal virtual TextBlock lblStatus
	{
		[DebuggerNonUserCode]
		get
		{
			return _lblStatus;
		}
		[MethodImpl(MethodImplOptions.Synchronized)]
		[DebuggerNonUserCode]
		set
		{
			_lblStatus = value;
		}
	}

	internal virtual TextBlock lblPoints
	{
		[DebuggerNonUserCode]
		get
		{
			return _lblPoints;
		}
		[MethodImpl(MethodImplOptions.Synchronized)]
		[DebuggerNonUserCode]
		set
		{
			_lblPoints = value;
		}
	}

	internal virtual TextBlock lblAtoms
	{
		[DebuggerNonUserCode]
		get
		{
			return _lblAtoms;
		}
		[MethodImpl(MethodImplOptions.Synchronized)]
		[DebuggerNonUserCode]
		set
		{
			_lblAtoms = value;
		}
	}

	internal virtual Button btnCheck
	{
		[DebuggerNonUserCode]
		get
		{
			return _btnCheck;
		}
		[MethodImpl(MethodImplOptions.Synchronized)]
		[DebuggerNonUserCode]
		set
		{
			RoutedEventHandler value2 = btnCheck_Click;
			if (_btnCheck != null)
			{
				_btnCheck.Click -= value2;
			}
			_btnCheck = value;
			if (_btnCheck != null)
			{
				_btnCheck.Click += value2;
			}
		}
	}

	internal virtual Button btnEndCreate
	{
		[DebuggerNonUserCode]
		get
		{
			return _btnEndCreate;
		}
		[MethodImpl(MethodImplOptions.Synchronized)]
		[DebuggerNonUserCode]
		set
		{
			RoutedEventHandler value2 = btnEndCreate_Click;
			if (_btnEndCreate != null)
			{
				_btnEndCreate.Click -= value2;
			}
			_btnEndCreate = value;
			if (_btnEndCreate != null)
			{
				_btnEndCreate.Click += value2;
			}
		}
	}

	internal virtual Button btnEndGame
	{
		[DebuggerNonUserCode]
		get
		{
			return _btnEndGame;
		}
		[MethodImpl(MethodImplOptions.Synchronized)]
		[DebuggerNonUserCode]
		set
		{
			RoutedEventHandler value2 = btnEndGame_Click;
			if (_btnEndGame != null)
			{
				_btnEndGame.Click -= value2;
			}
			_btnEndGame = value;
			if (_btnEndGame != null)
			{
				_btnEndGame.Click += value2;
			}
		}
	}

	internal virtual Grid grdPlayField
	{
		[DebuggerNonUserCode]
		get
		{
			return _grdPlayField;
		}
		[MethodImpl(MethodImplOptions.Synchronized)]
		[DebuggerNonUserCode]
		set
		{
			_grdPlayField = value;
		}
	}

	internal virtual Viewbox MenyHolder
	{
		[DebuggerNonUserCode]
		get
		{
			return _MenyHolder;
		}
		[MethodImpl(MethodImplOptions.Synchronized)]
		[DebuggerNonUserCode]
		set
		{
			_MenyHolder = value;
		}
	}

	internal virtual Button btnResume
	{
		[DebuggerNonUserCode]
		get
		{
			return _btnResume;
		}
		[MethodImpl(MethodImplOptions.Synchronized)]
		[DebuggerNonUserCode]
		set
		{
			_btnResume = value;
		}
	}

	internal virtual Button btnRandomeGame
	{
		[DebuggerNonUserCode]
		get
		{
			return _btnRandomeGame;
		}
		[MethodImpl(MethodImplOptions.Synchronized)]
		[DebuggerNonUserCode]
		set
		{
			RoutedEventHandler value2 = btnRandomeGame_Click;
			if (_btnRandomeGame != null)
			{
				_btnRandomeGame.Click -= value2;
			}
			_btnRandomeGame = value;
			if (_btnRandomeGame != null)
			{
				_btnRandomeGame.Click += value2;
			}
		}
	}

	internal virtual ComboBox cbxNumberOfBalls
	{
		[DebuggerNonUserCode]
		get
		{
			return _cbxNumberOfBalls;
		}
		[MethodImpl(MethodImplOptions.Synchronized)]
		[DebuggerNonUserCode]
		set
		{
			_cbxNumberOfBalls = value;
		}
	}

	internal virtual Button btnCreateGame
	{
		[DebuggerNonUserCode]
		get
		{
			return _btnCreateGame;
		}
		[MethodImpl(MethodImplOptions.Synchronized)]
		[DebuggerNonUserCode]
		set
		{
			RoutedEventHandler value2 = btnCreateGame_Click;
			if (_btnCreateGame != null)
			{
				_btnCreateGame.Click -= value2;
			}
			_btnCreateGame = value;
			if (_btnCreateGame != null)
			{
				_btnCreateGame.Click += value2;
			}
		}
	}

	internal virtual Button btnGamerscore
	{
		[DebuggerNonUserCode]
		get
		{
			return _btnGamerscore;
		}
		[MethodImpl(MethodImplOptions.Synchronized)]
		[DebuggerNonUserCode]
		set
		{
			RoutedEventHandler value2 = btnGamerscore_Click;
			if (_btnGamerscore != null)
			{
				_btnGamerscore.Click -= value2;
			}
			_btnGamerscore = value;
			if (_btnGamerscore != null)
			{
				_btnGamerscore.Click += value2;
			}
		}
	}

	internal virtual Button btnStartTheGame
	{
		[DebuggerNonUserCode]
		get
		{
			return _btnStartTheGame;
		}
		[MethodImpl(MethodImplOptions.Synchronized)]
		[DebuggerNonUserCode]
		set
		{
			RoutedEventHandler value2 = btnStartTheGame_Click;
			if (_btnStartTheGame != null)
			{
				_btnStartTheGame.Click -= value2;
			}
			_btnStartTheGame = value;
			if (_btnStartTheGame != null)
			{
				_btnStartTheGame.Click += value2;
			}
		}
	}

	internal virtual Button btnExit
	{
		[DebuggerNonUserCode]
		get
		{
			return _btnExit;
		}
		[MethodImpl(MethodImplOptions.Synchronized)]
		[DebuggerNonUserCode]
		set
		{
			RoutedEventHandler value2 = btnExit_Click;
			if (_btnExit != null)
			{
				_btnExit.Click -= value2;
			}
			_btnExit = value;
			if (_btnExit != null)
			{
				_btnExit.Click += value2;
			}
		}
	}

	[DebuggerNonUserCode]
	private static void __ENCAddToList(object value)
	{
		checked
		{
			lock (__ENCList)
			{
				if (__ENCList.Count == __ENCList.Capacity)
				{
					int num = 0;
					int num2 = __ENCList.Count - 1;
					int num3 = 0;
					while (true)
					{
						int num4 = num3;
						int num5 = num2;
						if (num4 > num5)
						{
							break;
						}
						WeakReference weakReference = __ENCList[num3];
						if (weakReference.IsAlive)
						{
							if (num3 != num)
							{
								__ENCList[num] = __ENCList[num3];
							}
							num++;
						}
						num3++;
					}
					__ENCList.RemoveRange(num, __ENCList.Count - num);
					__ENCList.Capacity = __ENCList.Count;
				}
				__ENCList.Add(new WeakReference(RuntimeHelpers.GetObjectValue(value)));
			}
		}
	}

	public MainWindow()
	{
		MouseLeftButtonDown += MainWindow_MouseLeftButtonDown;
		SizeChanged += MainWindow_SizeChanged;
		StateChanged += MainWindow_StateChanged;
		Loaded += MainWindow_Loaded;
		__ENCAddToList(this);
		_imageDir = new Dictionary<Image, BallInfo>();
		_imgPlasedBall = new Dictionary<Image, BallInfo>();
		_ToDoType = ToDoType.Nothing;
		_CountDeflections = 0;
		_points = 0;
		_startTime = DateAndTime.Now;
		_HGame = new Score();
		_ListOfGame = new GameList();
		InitializeComponent();
		GameScoresHolder.Initialize();
		_ListOfGame.Load();
	}

	public void Points(int point)
	{
		checked
		{
			if (point == 0)
			{
				_points = 0;
			}
			else
			{
				_points += point;
			}
			lblPoints.Text = Conversions.ToString(_points);
		}
	}

	private void btnExit_Click(object sender, RoutedEventArgs e)
	{
		if (MessageBox.Show("Do you like to close the game?", "Close game", MessageBoxButton.YesNo, MessageBoxImage.Question) == MessageBoxResult.Yes)
		{
			Close();
		}
	}

	private void CleanUP()
	{
		List<object> list = new List<object>();
		foreach (object child in grdPlayField.Children)
		{
			object objectValue = RuntimeHelpers.GetObjectValue(child);
			if (((object)objectValue.GetType() == typeof(TextBlock)) | ((object)objectValue.GetType() == typeof(Image)))
			{
				list.Add(RuntimeHelpers.GetObjectValue(objectValue));
			}
		}
		foreach (object item in list)
		{
			object objectValue2 = RuntimeHelpers.GetObjectValue(item);
			grdPlayField.Children.Remove((UIElement)objectValue2);
		}
		int num = 1;
		checked
		{
			int num5;
			int num4;
			do
			{
				int num2 = 1;
				int num3;
				do
				{
					Image image = new Image();
					image.Name = "Ball1";
					image.VerticalAlignment = VerticalAlignment.Center;
					image.Width = 60.0;
					image.Height = 60.0;
					image.MouseDown += ImgBackMouseDown;
					image.Source = new BitmapImage(new Uri("pack://application:,,,/Images/Back.png"));
					grdPlayField.Children.Add(image);
					Grid.SetRow(image, num);
					Grid.SetColumn(image, num2);
					num2++;
					num3 = num2;
					num4 = 8;
				}
				while (num3 <= num4);
				num++;
				num5 = num;
				num4 = 8;
			}
			while (num5 <= num4);
			int num6 = 1;
			FontWeight fontWeight = default;
			int num7;
			do
			{
				TextBlock textBlock = new TextBlock();
				textBlock.Text = Conversions.ToString(num6);
				textBlock.MouseDown += txtBMouseDown;
				textBlock.VerticalAlignment = VerticalAlignment.Center;
				textBlock.HorizontalAlignment = HorizontalAlignment.Center;
				object obj = new FontWeightConverter().ConvertFromString("Bold");
				textBlock.FontWeight = ((obj != null) ? ((FontWeight)obj) : fontWeight);
				textBlock.FontSize = 40.0;
				grdPlayField.Children.Add(textBlock);
				Grid.SetRow(textBlock, num6);
				Grid.SetColumn(textBlock, 0);
				num6++;
				num7 = num6;
				num4 = 8;
			}
			while (num7 <= num4);
			int num8 = 1;
			int num9;
			do
			{
				TextBlock textBlock2 = new TextBlock();
				textBlock2.Text = Conversions.ToString(num8 + 8);
				textBlock2.MouseDown += txtBMouseDown;
				textBlock2.VerticalAlignment = VerticalAlignment.Center;
				textBlock2.HorizontalAlignment = HorizontalAlignment.Center;
				object obj2 = new FontWeightConverter().ConvertFromString("Bold");
				textBlock2.FontWeight = ((obj2 != null) ? ((FontWeight)obj2) : fontWeight);
				textBlock2.FontSize = 40.0;
				grdPlayField.Children.Add(textBlock2);
				Grid.SetRow(textBlock2, 10);
				Grid.SetColumn(textBlock2, num8);
				num8++;
				num9 = num8;
				num4 = 8;
			}
			while (num9 <= num4);
			int num10 = 8;
			int num11;
			do
			{
				TextBlock textBlock3 = new TextBlock();
				textBlock3.Text = Conversions.ToString(25 - num10);
				textBlock3.MouseDown += txtBMouseDown;
				textBlock3.VerticalAlignment = VerticalAlignment.Center;
				textBlock3.HorizontalAlignment = HorizontalAlignment.Center;
				object obj3 = new FontWeightConverter().ConvertFromString("Bold");
				textBlock3.FontWeight = ((obj3 != null) ? ((FontWeight)obj3) : fontWeight);
				textBlock3.FontSize = 40.0;
				grdPlayField.Children.Add(textBlock3);
				Grid.SetRow(textBlock3, num10);
				Grid.SetColumn(textBlock3, 10);
				num10 += -1;
				num11 = num10;
				num4 = 1;
			}
			while (num11 >= num4);
			int num12 = 1;
			int num13;
			do
			{
				TextBlock textBlock4 = new TextBlock();
				textBlock4.Text = Conversions.ToString(33 - num12);
				textBlock4.MouseDown += txtBMouseDown;
				textBlock4.VerticalAlignment = VerticalAlignment.Center;
				textBlock4.HorizontalAlignment = HorizontalAlignment.Center;
				object obj4 = new FontWeightConverter().ConvertFromString("Bold");
				textBlock4.FontWeight = ((obj4 != null) ? ((FontWeight)obj4) : fontWeight);
				textBlock4.FontSize = 40.0;
				grdPlayField.Children.Add(textBlock4);
				Grid.SetRow(textBlock4, 0);
				Grid.SetColumn(textBlock4, num12);
				num12++;
				num13 = num12;
				num4 = 8;
			}
			while (num13 <= num4);
			_imgPlasedBall.Clear();
		}
	}

	private void MainWindow_Loaded(object sender, RoutedEventArgs e)
	{
		_ListOfGame.Load();
		CleanUP();
	}

	private void ImgBackMouseDown(object sender, MouseButtonEventArgs e)
	{
		if (_ToDoType == ToDoType.SetupGame)
		{
			Image element = (Image)sender;
			int column = Grid.GetColumn(element);
			int row = Grid.GetRow(element);
			Image image = new Image();
			image.Name = "Ball1";
			image.VerticalAlignment = VerticalAlignment.Center;
			image.Width = 60.0;
			image.Height = 60.0;
			image.MouseDown += ImgBallMouseDown;
			image.Source = new BitmapImage(new Uri("pack://application:,,,/Images/Ball2.png"));
			grdPlayField.Children.Add(image);
			Grid.SetColumn(image, column);
			Grid.SetRow(image, row);
			BallInfo ballInfo = new BallInfo();
			ballInfo.X = column;
			ballInfo.Y = row;
			_imageDir.Add(image, ballInfo);
		}
		else if (_ToDoType == ToDoType.PlayingGame && _imgPlasedBall.Count < _imageDir.Count)
		{
			Image element2 = (Image)sender;
			int column2 = Grid.GetColumn(element2);
			int row2 = Grid.GetRow(element2);
			Image image2 = new Image();
			image2.Name = "Ball1";
			image2.VerticalAlignment = VerticalAlignment.Center;
			image2.Width = 60.0;
			image2.Height = 60.0;
			image2.MouseDown += ImgPlaceBallMouseDown;
			image2.Source = new BitmapImage(new Uri("pack://application:,,,/Images/Ball2.png"));
			grdPlayField.Children.Add(image2);
			Grid.SetColumn(image2, column2);
			Grid.SetRow(image2, row2);
			BallInfo ballInfo2 = new BallInfo();
			ballInfo2.X = column2;
			ballInfo2.Y = row2;
			_imgPlasedBall.Add(image2, ballInfo2);
			lblAtoms.Text = Conversions.ToString(_imgPlasedBall.Count) + "/" + Conversions.ToString(_imageDir.Count);
			if (_imgPlasedBall.Count == _imageDir.Count)
			{
				btnCheck.Visibility = Visibility.Visible;
			}
		}
	}

	private void ImgBallMouseDown(object sender, MouseButtonEventArgs e)
	{
		Image image = (Image)sender;
		_imageDir.Remove(image);
		grdPlayField.Children.Remove(image);
	}

	private void ImgPlaceBallMouseDown(object sender, MouseButtonEventArgs e)
	{
		Image image = (Image)sender;
		_imgPlasedBall.Remove(image);
		grdPlayField.Children.Remove(image);
		btnCheck.Visibility = Visibility.Collapsed;
		lblAtoms.Text = Conversions.ToString(_imgPlasedBall.Count) + "/" + Conversions.ToString(_imageDir.Count);
	}

	private void txtBMouseDown(object sender, MouseButtonEventArgs e)
	{
		if (_ToDoType != ToDoType.PlayingGame)
		{
			return;
		}
		TextBlock textBlock = (TextBlock)sender;
		int num = Conversions.ToInteger(textBlock.Text);
		ReturnValue returnValue = new ReturnValue();
		checked
		{
			if (num < 9)
			{
				returnValue = SearchBall(0, num, SearchDirection.Left);
			}
			else if (num < 17)
			{
				returnValue = SearchBall(num - 8, 9, SearchDirection.Upp);
			}
			else if (num < 25)
			{
				returnValue = SearchBall(9, 25 - num, SearchDirection.Right);
			}
			else if (num < 33)
			{
				returnValue = SearchBall(33 - num, 0, SearchDirection.Down);
			}
			Debug.Print("END");
			int row = Grid.GetRow(textBlock);
			int column = Grid.GetColumn(textBlock);
			FontWeight fontWeight = default;
			if (returnValue.ReturnType == RetunTypes.Hit)
			{
				Points(1);
				Image image = new Image();
				image.Name = "Hit";
				image.VerticalAlignment = VerticalAlignment.Center;
				image.Width = 60.0;
				image.Height = 60.0;
				image.Source = new BitmapImage(new Uri("pack://application:,,,/Images/Hit.png"));
				grdPlayField.Children.Add(image);
				Grid.SetRow(image, row);
				Grid.SetColumn(image, column);
			}
			else if (returnValue.ReturnType == RetunTypes.Reflection)
			{
				Points(1);
				Image image2 = new Image();
				image2.Name = "Reflection";
				image2.VerticalAlignment = VerticalAlignment.Center;
				image2.Width = 60.0;
				image2.Height = 60.0;
				image2.Source = new BitmapImage(new Uri("pack://application:,,,/Images/Reflection.png"));
				grdPlayField.Children.Add(image2);
				Grid.SetRow(image2, row);
				Grid.SetColumn(image2, column);
			}
			else if (returnValue.ReturnType == RetunTypes.Deflection)
			{
				Points(2);
				Image image3 = new Image();
				image3.Name = "Deflections";
				image3.VerticalAlignment = VerticalAlignment.Center;
				image3.Width = 60.0;
				image3.Height = 60.0;
				image3.Source = new BitmapImage(new Uri("pack://application:,,,/Images/Deflection" + Conversions.ToString(_CountDeflections) + ".png"));
				grdPlayField.Children.Add(image3);
				Grid.SetRow(image3, row);
				Grid.SetColumn(image3, column);
				TextBlock element = new TextBlock();
				foreach (object child in grdPlayField.Children)
				{
					object objectValue = RuntimeHelpers.GetObjectValue(child);
					if (((object)objectValue.GetType() == typeof(TextBlock) && Operators.CompareString((objectValue as TextBlock).Text, Conversions.ToString(returnValue.ReturnNumber), TextCompare: false) == 0) ? true : false)
					{
						element = (TextBlock)objectValue;
						break;
					}
				}
				int row2 = Grid.GetRow(element);
				int column2 = Grid.GetColumn(element);
				grdPlayField.Children.Remove(element);
				int value = row2;
				int value2 = column2;
				Image image4 = new Image();
				image4.Name = "Deflections";
				image4.VerticalAlignment = VerticalAlignment.Center;
				image4.Width = 60.0;
				image4.Height = 60.0;
				image4.Source = new BitmapImage(new Uri("pack://application:,,,/Images/Deflection" + Conversions.ToString(_CountDeflections) + ".png"));
				grdPlayField.Children.Add(image4);
				Grid.SetRow(image4, value);
				Grid.SetColumn(image4, value2);
				TextBlock textBlock2 = new TextBlock();
				textBlock2.Text = Conversions.ToString(returnValue.ReturnNumber);
				textBlock2.Foreground = Brushes.Snow;
				textBlock2.VerticalAlignment = VerticalAlignment.Center;
				textBlock2.HorizontalAlignment = HorizontalAlignment.Center;
				object obj = new FontWeightConverter().ConvertFromString("Bold");
				textBlock2.FontWeight = ((obj != null) ? ((FontWeight)obj) : fontWeight);
				textBlock2.FontSize = 40.0;
				grdPlayField.Children.Add(textBlock2);
				Grid.SetRow(textBlock2, row2);
				Grid.SetColumn(textBlock2, column2);
				_CountDeflections++;
			}
			grdPlayField.Children.Remove(textBlock);
			textBlock = new TextBlock();
			textBlock.Text = Conversions.ToString(num);
			textBlock.Foreground = Brushes.Snow;
			textBlock.VerticalAlignment = VerticalAlignment.Center;
			textBlock.HorizontalAlignment = HorizontalAlignment.Center;
			TextBlock textBlock3 = textBlock;
			object obj2 = new FontWeightConverter().ConvertFromString("Bold");
			textBlock3.FontWeight = ((obj2 != null) ? ((FontWeight)obj2) : fontWeight);
			textBlock.FontSize = 40.0;
			grdPlayField.Children.Add(textBlock);
			Grid.SetRow(textBlock, row);
			Grid.SetColumn(textBlock, column);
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

	private void btnCheck_Click(object sender, RoutedEventArgs e)
	{
		checked
		{
			if (_ToDoType == ToDoType.SetupGame)
			{
				ClearBoard();
			}
			else
			{
				if (_ToDoType != ToDoType.PlayingGame)
				{
					return;
				}
				int num = 0;
				_Closure_0024__20 obj = default;
				foreach (KeyValuePair<Image, BallInfo> item in _imgPlasedBall)
				{
					obj = new _Closure_0024__20(obj);
					obj._0024VB_0024Local_cB = item;
					if (_imageDir.Where(obj._Lambda_0024__58).Count() > 0)
					{
						num++;
					}
				}
				if (num == _imageDir.Count)
				{
					_HGame.Points = _points;
					_HGame.Timetaken = DateAndTime.Now.Subtract(_startTime).Ticks;
					GameScoresHolder.MyScores.Scores.Add(_HGame);
					GameScoresHolder.MyScores.Save();
					Scoore scoore = new Scoore();
					scoore.ShowDialog();
					_ToDoType = ToDoType.Nothing;
					MenyHolder.Visibility = Visibility.Visible;
					btnEndCreate.Visibility = Visibility.Collapsed;
					btnCheck.Visibility = Visibility.Collapsed;
					btnEndGame.Visibility = Visibility.Collapsed;
					_imageDir.Clear();
					btnStartTheGame.Visibility = Visibility.Collapsed;
				}
				else
				{
					Points(5 * (_imageDir.Count - num));
					MessageBox.Show("You have missed " + Conversions.ToString(_imageDir.Count - num));
				}
			}
		}
	}

	private void ClearBoard()
	{
		_CountDeflections = 0;
		_imageDir.Clear();
		CleanUP();
	}

	private void btnCreateGame_Click(object sender, RoutedEventArgs e)
	{
		if (_ToDoType == ToDoType.SetupGame)
		{
			return;
		}
		CleanUP();
		MenyHolder.Visibility = Visibility.Collapsed;
		btnEndCreate.Visibility = Visibility.Visible;
		btnCheck.Content = "Clear";
		btnCheck.Visibility = Visibility.Visible;
		_ToDoType = ToDoType.SetupGame;
		foreach (KeyValuePair<Image, BallInfo> item in _imageDir)
		{
			if (!grdPlayField.Children.Contains(item.Key))
			{
				item.Key.MouseDown += ImgBallMouseDown;
				grdPlayField.Children.Add(item.Key);
				Grid.SetColumn(item.Key, item.Value.X);
				Grid.SetRow(item.Key, item.Value.Y);
			}
			item.Key.Visibility = Visibility.Visible;
		}
	}

	private void btnEndCreate_Click(object sender, RoutedEventArgs e)
	{
		if (_imageDir.Count > 0)
		{
			btnStartTheGame.Visibility = Visibility.Visible;
		}
		else
		{
			btnStartTheGame.Visibility = Visibility.Collapsed;
		}
		if (_imageDir.Count > 0)
		{
			QuestionAsk questionAsk = new QuestionAsk();
			questionAsk.lblQuestionAsk.Text = "Enter a Game name pleas.";
			questionAsk.Title = "New game";
			questionAsk.Closing += [SpecialName] (object s, CancelEventArgs a) =>
			{
				if (!questionAsk.IsCancel)
				{
					if (Operators.CompareString(questionAsk.txtQouestionAnswer.Text, "", TextCompare: false) == 0)
					{
						questionAsk.lblError.Text = "Can not leave blank";
						a.Cancel = true;
					}
					else if (_ListOfGame.GameNameExists(questionAsk.txtQouestionAnswer.Text))
					{
						questionAsk.lblError.Text = "Game allready exists";
						a.Cancel = true;
					}
					else
					{
						var enumerable = from i in _imageDir
							orderby i.Value.Y, i.Value.X
							select new
							{
								i.Value.X,
								i.Value.Y
							};
						Gameinfo gameinfo = new Gameinfo
						{
							Name = questionAsk.txtQouestionAnswer.Text
						};
						foreach (var item in enumerable)
						{
							gameinfo.AddPlacment(new BallInfo
							{
								X = item.X,
								Y = item.Y
							});
						}
						_ListOfGame.Add(gameinfo);
						_ListOfGame.Save();
					}
				}
				if (MessageBox.Show("Do you like to end createmode", "Question", MessageBoxButton.YesNo) == MessageBoxResult.Yes)
				{
					_ToDoType = ToDoType.Nothing;
					MenyHolder.Visibility = Visibility.Visible;
					btnEndCreate.Visibility = Visibility.Collapsed;
					btnCheck.Visibility = Visibility.Collapsed;
				}
			};
			questionAsk.ShowDialog();
		}
		else
		{
			_ToDoType = ToDoType.Nothing;
			MenyHolder.Visibility = Visibility.Visible;
			btnEndCreate.Visibility = Visibility.Collapsed;
			btnCheck.Visibility = Visibility.Collapsed;
		}
	}

	private void btnEndGame_Click(object sender, RoutedEventArgs e)
	{
		_ToDoType = ToDoType.Nothing;
		MenyHolder.Visibility = Visibility.Visible;
		btnEndGame.Visibility = Visibility.Collapsed;
		btnCheck.Visibility = Visibility.Collapsed;
		ClearBoard();
	}

	private void btnStartTheGame_Click(object sender, RoutedEventArgs e)
	{
		StartGame();
	}

	private void StartGame()
	{
		CleanUP();
		_startTime = DateAndTime.Now;
		MenyHolder.Visibility = Visibility.Collapsed;
		_ToDoType = ToDoType.PlayingGame;
		btnEndGame.Visibility = Visibility.Visible;
		_CountDeflections = 0;
		Points(0);
		lblAtoms.Text = "0/" + Conversions.ToString(_imageDir.Count);
		btnCheck.Visibility = Visibility.Collapsed;
		btnCheck.Content = "Check";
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
		lblStatus.Text = CryptItNow.Encrypt(text);
		_HGame = new Score
		{
			Gameid = lblStatus.Text,
			NumberOfAtoms = _imageDir.Count,
			PlayDate = DateAndTime.Now,
			Points = 0,
			Timetaken = 0L
		};
	}

	private void btnRandomeGame_Click(object sender, RoutedEventArgs e)
	{
		_imageDir.Clear();
		int num = Conversions.ToInteger(NewLateBinding.LateGet(cbxNumberOfBalls.SelectedValue, null, "Content", new object[0], null, null, null));
		Random random = new Random();
		int num2 = num;
		int num3 = 1;
		checked
		{
			_Closure_0024__22 obj = default;
			while (true)
			{
				int num4 = num3;
				int num5 = num2;
				if (num4 > num5)
				{
					break;
				}
				obj = new _Closure_0024__22(obj);
				Image image = new Image();
				obj._0024VB_0024Local_col = random.Next(1, 8);
				obj._0024VB_0024Local_row = random.Next(1, 8);
				if (_imageDir.Where(obj._Lambda_0024__66).Count() == 0)
				{
					Image image2 = new Image();
					image2.Name = "Ball" + Conversions.ToString(num3);
					image2.VerticalAlignment = VerticalAlignment.Center;
					image2.Width = 60.0;
					image2.Height = 60.0;
					image2.Source = new BitmapImage(new Uri("pack://application:,,,/Images/Ball2.png"));
					grdPlayField.Children.Add(image2);
					Grid.SetColumn(image2, obj._0024VB_0024Local_col);
					Grid.SetRow(image2, obj._0024VB_0024Local_row);
					BallInfo ballInfo = new BallInfo();
					ballInfo.X = obj._0024VB_0024Local_col;
					ballInfo.Y = obj._0024VB_0024Local_row;
					_imageDir.Add(image2, ballInfo);
				}
				else
				{
					num3--;
				}
				num3++;
			}
			CleanUP();
			if (_imageDir.Count > 0)
			{
				btnStartTheGame.Visibility = Visibility.Visible;
			}
			else
			{
				btnStartTheGame.Visibility = Visibility.Collapsed;
			}
			StartGame();
		}
	}

	private void btnGamerscore_Click(object sender, RoutedEventArgs e)
	{
		Scoore scoore = new Scoore();
		scoore.Closed += [SpecialName] (object s, EventArgs a) =>
		{
			if (scoore.LoadGame)
			{
				_imageDir.Clear();
				Image image = new Image();
				int num = 0;
				foreach (BallInfo placment in scoore.ReturnGameInfo.Placments)
				{
					int x = placment.X;
					int y = placment.Y;
					Image image2 = new Image
					{
						Name = "Ball" + Conversions.ToString(num),
						VerticalAlignment = VerticalAlignment.Center,
						Width = 60.0,
						Height = 60.0,
						Source = new BitmapImage(new Uri("pack://application:,,,/Images/Ball2.png"))
					};
					grdPlayField.Children.Add(image2);
					Grid.SetColumn(image2, x);
					Grid.SetRow(image2, y);
					BallInfo value = new BallInfo
					{
						X = x,
						Y = y
					};
					_imageDir.Add(image2, value);
					num = checked(num + 1);
				}
				CleanUP();
				if (_imageDir.Count > 0)
				{
					btnStartTheGame.Visibility = Visibility.Visible;
				}
				else
				{
					btnStartTheGame.Visibility = Visibility.Collapsed;
				}
				StartGame();
			}
		};
		scoore.ShowDialog();
	}

	private void btnMNormalize_Click(object sender, RoutedEventArgs e)
	{
		if (WindowState == WindowState.Maximized)
		{
			WindowState = WindowState.Normal;
		}
		else
		{
			WindowState = WindowState.Maximized;
		}
	}

	private void btnMinimize_Click(object sender, RoutedEventArgs e)
	{
		WindowState = WindowState.Minimized;
	}

	private void MainWindow_MouseLeftButtonDown(object sender, MouseButtonEventArgs e)
	{
		DragMove();
	}

	private void MainWindow_SizeChanged(object sender, SizeChangedEventArgs e)
	{
	}

	private void MainWindow_StateChanged(object sender, EventArgs e)
	{
		if (WindowState == WindowState.Normal)
		{
			ImgNorm.Source = new BitmapImage(new Uri("/BlackBox;component/Images\\Normalize-32.png", UriKind.Relative));
		}
		else if (WindowState == WindowState.Maximized)
		{
			ImgNorm.Source = new BitmapImage(new Uri("/BlackBox;component/Images\\Maximize-32.png", UriKind.Relative));
		}
	}
}
