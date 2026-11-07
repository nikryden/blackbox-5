using System;
using System.Collections.Generic;
using System.Diagnostics;
using System.Runtime.CompilerServices;
using System.Windows;
using System.Windows.Controls;
using System.Windows.Markup;
using Microsoft.VisualBasic.CompilerServices;

namespace BlackBox;

[DesignerGenerated]
public partial class QuestionAsk : Window, IComponentConnector
{
	private static List<WeakReference> __ENCList = new List<WeakReference>();

	public bool IsCancel;

	[AccessedThroughProperty("btnOk")]
	private Button _btnOk;

	[AccessedThroughProperty("StackPanel1")]
	private StackPanel _StackPanel1;

	[AccessedThroughProperty("lblQuestionAsk")]
	private TextBlock _lblQuestionAsk;

	[AccessedThroughProperty("lblError")]
	private TextBlock _lblError;

	[AccessedThroughProperty("txtQouestionAnswer")]
	private TextBox _txtQouestionAnswer;

	[AccessedThroughProperty("btnCancel")]
	private Button _btnCancel;

	internal virtual Button btnOk
	{
		[DebuggerNonUserCode]
		get
		{
			return _btnOk;
		}
		[MethodImpl(MethodImplOptions.Synchronized)]
		[DebuggerNonUserCode]
		set
		{
			RoutedEventHandler value2 = btnOk_Click;
			if (_btnOk != null)
			{
				_btnOk.Click -= value2;
			}
			_btnOk = value;
			if (_btnOk != null)
			{
				_btnOk.Click += value2;
			}
		}
	}

	internal virtual StackPanel StackPanel1
	{
		[DebuggerNonUserCode]
		get
		{
			return _StackPanel1;
		}
		[MethodImpl(MethodImplOptions.Synchronized)]
		[DebuggerNonUserCode]
		set
		{
			_StackPanel1 = value;
		}
	}

	internal virtual TextBlock lblQuestionAsk
	{
		[DebuggerNonUserCode]
		get
		{
			return _lblQuestionAsk;
		}
		[MethodImpl(MethodImplOptions.Synchronized)]
		[DebuggerNonUserCode]
		set
		{
			_lblQuestionAsk = value;
		}
	}

	internal virtual TextBlock lblError
	{
		[DebuggerNonUserCode]
		get
		{
			return _lblError;
		}
		[MethodImpl(MethodImplOptions.Synchronized)]
		[DebuggerNonUserCode]
		set
		{
			_lblError = value;
		}
	}

	internal virtual TextBox txtQouestionAnswer
	{
		[DebuggerNonUserCode]
		get
		{
			return _txtQouestionAnswer;
		}
		[MethodImpl(MethodImplOptions.Synchronized)]
		[DebuggerNonUserCode]
		set
		{
			_txtQouestionAnswer = value;
		}
	}

	internal virtual Button btnCancel
	{
		[DebuggerNonUserCode]
		get
		{
			return _btnCancel;
		}
		[MethodImpl(MethodImplOptions.Synchronized)]
		[DebuggerNonUserCode]
		set
		{
			RoutedEventHandler value2 = btnCancel_Click;
			if (_btnCancel != null)
			{
				_btnCancel.Click -= value2;
			}
			_btnCancel = value;
			if (_btnCancel != null)
			{
				_btnCancel.Click += value2;
			}
		}
	}

	public QuestionAsk()
	{
		__ENCAddToList(this);
		IsCancel = false;
		InitializeComponent();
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

	private void btnOk_Click(object sender, RoutedEventArgs e)
	{
		Close();
	}

	private void btnCancel_Click(object sender, RoutedEventArgs e)
	{
		IsCancel = true;
		Close();
	}
}
